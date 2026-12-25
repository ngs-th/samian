<?php

namespace App\Livewire\Shell;

use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Support\TenantProvisioning;
use App\Domain\Tenant\Support\WorkspaceSwitchService;
use App\Domain\Tenant\Tenant;
use App\Support\Session\StoreUnavailable;
use App\Support\StoreBusy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * W-25 add-workspace modal (E01-REQ-25). Type is locked to the missing
 * workspace type, name only. Provisioning is idempotent by (owner_id, type);
 * on success the new workspace becomes the active session workspace and the
 * browser lands on onboarding step 2 of 3. On failure the source workspace
 * stays active, the modal stays open and the typed name is preserved.
 */
final class WorkspacePanel extends Component
{
    #[Locked]
    public string $missingType = '';

    #[Locked]
    public string $sourceBadge = '';

    public string $name = '';

    public ?string $addError = null;

    public function mount(string $missingType, string $sourceBadge): void
    {
        $this->missingType = $missingType;
        $this->sourceBadge = $sourceBadge;
    }

    public function create(TenantProvisioning $provisioning, WorkspaceSwitchService $switcher): void
    {
        $this->resetErrorBag();
        $this->addError = null;

        if (! in_array($this->missingType, Tenant::TYPES, true)) {
            $this->addError = 'มีทั้งบัญชีส่วนตัวและบริษัทแล้ว';

            return;
        }

        $clean = trim(preg_replace('/\s+/u', ' ', $this->name) ?? '');

        if ($clean === '') {
            $this->addError('name', 'กรุณากรอกชื่อบัญชี');

            return;
        }

        if (mb_strlen($clean) > 80) {
            $this->addError('name', 'ชื่อบัญชีต้องไม่เกิน 80 ตัวอักษร');

            return;
        }

        $ownerId = (int) auth()->id();
        $request = app(Request::class);

        try {
            $created = $provisioning->provisionOwner($this->missingType, $clean, $ownerId);
            $result = $switcher->switchTo($request, $ownerId, $created->id);
        } catch (StoreUnavailable $e) {
            // The store refused the switch. The 503 page states the real outcome; it must not read as a failed add.
            throw $e;
        } catch (Throwable $e) {
            // A busy store is not a failed add: the 503 page states the real outcome.
            if (StoreBusy::isBusy($e)) {
                throw $e;
            }

            $active = app(TenantContext::class)->current();
            $badge = $active instanceof Tenant ? $active->badgeLabel() : $this->sourceBadge;
            $this->addError = 'สร้างบัญชีไม่สำเร็จ คุณยังอยู่ใน '.$badge;

            return;
        }

        $target = $result['tenant'];
        $this->name = '';
        // last_tenant_id already persisted by WorkspaceActivator inside switchTo().

        if (! $result['onboarded']) {
            $this->redirectRoute('tenant.onboarding', ['tenant' => $target->id, 'step' => 2]);

            return;
        }

        $this->redirectRoute('tenant.overview', ['tenant' => $target->id]);
    }

    public function render(): View
    {
        $type = $this->missingType === 'company' ? 'company' : ($this->missingType === 'personal' ? 'personal' : null);

        return view('livewire.shell.workspace-panel', [
            'type' => $type,
            'typeTitle' => $type === 'company' ? 'เพิ่มบัญชีบริษัท' : ($type === 'personal' ? 'เพิ่มบัญชีส่วนตัว' : ''),
            'sourceBadge' => $this->sourceBadge,
        ]);
    }
}
