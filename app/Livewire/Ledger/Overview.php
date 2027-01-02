<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\CashflowForecaster;
use App\Domain\Ledger\Satang;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\TenantContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * W-06 /t/{tenant}/overview: preserves the single money-hero real cash total
 * while surfacing live overdue/7-day pending alerts, a 30-day dashed cashflow
 * forecast line chart, and pending/tax summary links (E02-REQ-12).
 */
final class Overview extends Component
{
    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $ledger = app(TenantLedger::class);
        $accounts = $ledger->accounts();

        $total = 0;
        foreach ($accounts as $account) {
            if (! $account->isClosed()) {
                $total += $account->balanceSatang;
            }
        }

        $summary = null;
        $svg30 = null;
        $forecastError = null;

        try {
            $summary = app(CashflowForecaster::class)->overviewSummary($tenant);
            $svg30 = CashflowForecaster::buildSvgGeometry(
                $summary['forecast30']['dailySeries'],
                [],
                640,
                140,
            );
        } catch (\Throwable) {
            $forecastError = 'โหลดพยากรณ์กระแสเงินสดไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }

        return view('livewire.ledger.overview', [
            'tenant' => $tenant,
            'accounts' => $accounts,
            'totalSatang' => $total,
            'monthLabel' => $this->thaiMonth(now()->timezone('Asia/Bangkok')),
            'summary' => $summary,
            'svg30' => $svg30,
            'forecastError' => $forecastError,
            'satang' => Satang::class,
        ]);
    }

    private function thaiMonth(\DateTimeInterface $date): string
    {
        $months = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

        return $months[(int) $date->format('n')].' '.((int) $date->format('Y') + 543);
    }
}
