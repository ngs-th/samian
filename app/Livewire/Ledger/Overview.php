<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\TenantContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * W-06 real-cash baseline: one money-hero total from real accounts only
 * (allocation buckets excluded), plus the active real-account list.
 * Cashflow charts and pending bills belong to E02 and are not shown here.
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

        return view('livewire.ledger.overview', [
            'tenant' => $tenant,
            'accounts' => $accounts,
            'totalSatang' => $total,
            'monthLabel' => $this->thaiMonth(now()),
        ]);
    }

    private function thaiMonth(\DateTimeInterface $date): string
    {
        $months = [1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

        return $months[(int) $date->format('n')].' '.((int) $date->format('Y') + 543);
    }
}
