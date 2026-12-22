<?php

namespace App\Livewire\Ledger;

use App\Domain\Export\TenantExport;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use App\Livewire\Concerns\StaleGuard;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

/**
 * W-17 /t/{tenant}/settings — open data export (F7, E01-REQ-20/21, INV-6).
 * Available in every tenant state (active, read-only/degraded, suspended).
 */
final class Settings extends Component
{
    use StaleGuard;

    public ?string $exportError = null;

    public ?string $pendingReference = null;

    /** References whose build failed in this session; keep them from auto-resuming again. */
    public array $failedReferences = [];

    public function createExport(): void
    {
        $this->exportError = null;
        $this->failedReferences = [];
        $tenant = app(TenantContext::class)->current();

        if (! $tenant instanceof Tenant) {
            return;
        }

        try {
            $job = app(TenantExport::class)->begin($tenant);
            $this->pendingReference = (string) $job['reference_id'];
        } catch (Throwable) {
            $this->exportError = 'สร้างไฟล์ส่งออกไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }
    }

    /**
     * Second phase: build the ZIP for the building job so the UI shows
     * กำลังสร้าง first, then พร้อมดาวน์โหลด when this call returns.
     */
    public function completeExport(string $reference): void
    {
        $tenant = app(TenantContext::class)->current();
        if (! $tenant instanceof Tenant) {
            return;
        }

        try {
            $job = app(TenantExport::class)->complete($tenant, $reference);
            if ($this->pendingReference === $reference) {
                $this->pendingReference = null;
            }
            Flux::toast('สร้างไฟล์ส่งออก '.number_format((int) $job['total_records']).' รายการ พร้อมดาวน์โหลดแล้ว', 'ส่งออกข้อมูล '.$tenant->badgeLabel(), 4000, 'success');
        } catch (Throwable) {
            if ($this->pendingReference === $reference) {
                $this->pendingReference = null;
            }
            if (! in_array($reference, $this->failedReferences, true)) {
                $this->failedReferences[] = $reference;
            }
            $this->exportError = 'สร้างไฟล์ส่งออกไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }
    }

    public function retryExport(string $reference): void
    {
        $this->exportError = null;
        $this->failedReferences = array_values(array_diff($this->failedReferences, [$reference]));
        $tenant = app(TenantContext::class)->current();

        if (! $tenant instanceof Tenant) {
            return;
        }

        app(TenantExport::class)->deleteJob($tenant, $reference);
        $this->createExport();
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();

        if (! $tenant instanceof Tenant) {
            abort(404, 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        $rawJobs = app(TenantExport::class)->jobs($tenant);
        $jobs = array_map(fn (array $job): array => $this->present($tenant, $job), $rawJobs);
        $latest = $jobs[0] ?? null;
        $failed = ($latest['status'] ?? null) === 'failed' ? $latest : null;
        $interrupted = null;
        foreach ($rawJobs as $raw) {
            if (($raw['status'] ?? null) === 'building' && ! in_array((string) $raw['reference_id'], $this->failedReferences, true)) {
                $interrupted = (string) $raw['reference_id'];
                break;
            }
        }

        return view('livewire.ledger.settings', [
            'tenant' => $tenant,
            'jobs' => $jobs,
            'failed' => $failed,
            'exportError' => $this->exportError,
            'resumeReference' => $this->pendingReference ?? $interrupted,
        ]);
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function present(Tenant $tenant, array $job): array
    {
        $reference = (string) $job['reference_id'];
        $status = (string) $job['status'];
        if ($status === 'building' && in_array($reference, $this->failedReferences, true)) {
            $status = 'failed';
        }
        $checksum = is_string($job['zip_sha256'] ?? null) ? $job['zip_sha256'] : '';

        return [
            'reference' => $reference,
            'status' => $status,
            'status_label' => match ($status) {
                'ready' => 'พร้อมดาวน์โหลด',
                'building' => 'กำลังสร้าง',
                default => 'สร้างไม่สำเร็จ',
            },
            'created_label' => TenantExport::presentCreatedAt((string) ($job['created_at'] ?? '')),
            'total_records' => (int) ($job['total_records'] ?? 0),
            'records_label' => $status === 'building' ? '—' : ($status === 'ready' ? number_format((int) ($job['total_records'] ?? 0)) : '—'),
            'checksum_short' => $checksum !== '' ? substr($checksum, 0, 12).'…' : '—',
            'checksum_full' => $checksum !== '' ? $checksum : '—',
            'size_label' => isset($job['size_bytes']) && (int) $job['size_bytes'] > 0 ? number_format((int) $job['size_bytes'] / 1024, 1).' KB' : '—',
            'download_url' => $status === 'ready' ? route('tenant.exports.download', ['tenant' => $tenant->id, 'reference' => $reference]) : null,
            'error' => is_string($job['error'] ?? null) ? $job['error'] : ($status === 'failed' ? 'สร้างไฟล์ส่งออกไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ' : null),
        ];
    }
}
