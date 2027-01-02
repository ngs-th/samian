<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\CashflowForecaster;
use App\Domain\Ledger\Satang;
use App\Domain\Tenant\Support\TenantContext;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * W-07 /t/{tenant}/cashflow: read-only integer-satang cashflow forecast
 * across 30-day, 90-day, and custom Thai date windows (E02-REQ-10, E02-REQ-11).
 */
final class Cashflow extends Component
{
    #[Url(except: '30d')]
    public string $range = '30d';

    #[Url(except: '')]
    public string $start_date = '';

    #[Url(except: '')]
    public string $end_date = '';

    public function mount(): void
    {
        $tz = new DateTimeZone('Asia/Bangkok');
        $today = new DateTimeImmutable('today', $tz);

        if ($this->start_date === '') {
            $this->start_date = $today->format('Y-m-d');
        }
        if ($this->end_date === '') {
            $this->end_date = $today->modify('+30 days')->format('Y-m-d');
        }
    }

    public function updatedRange(string $value): void
    {
        $this->resetValidation();
        if (! in_array($value, ['30d', '90d', 'custom'], true)) {
            $this->range = '30d';
        }
    }

    public function updatedStartDate(): void
    {
        $this->resetValidation();
    }

    public function updatedEndDate(): void
    {
        $this->resetValidation();
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $forecaster = app(CashflowForecaster::class);
        $tz = new DateTimeZone('Asia/Bangkok');
        $today = new DateTimeImmutable('today', $tz);
        $todayStr = $today->format('Y-m-d');

        $range = in_array($this->range, ['30d', '90d', 'custom'], true) ? $this->range : '30d';
        [$windowStart, $windowEnd] = match ($range) {
            '90d' => [$todayStr, $today->modify('+90 days')->format('Y-m-d')],
            'custom' => [trim($this->start_date), trim($this->end_date)],
            default => [$todayStr, $today->modify('+30 days')->format('Y-m-d')],
        };

        $forecast = null;
        $svg = null;
        $readError = null;
        $rangeError = null;

        try {
            $forecast = $forecaster->forecast($windowStart, $windowEnd, $tenant, $todayStr);
            $svg = CashflowForecaster::buildSvgGeometry($forecast['dailySeries'], $forecast['weeklyBars'], 640, 220);
        } catch (InvalidArgumentException $e) {
            $rangeError = match ($e->getMessage()) {
                'RANGE_INVALID' => 'วันที่เริ่มต้นต้องไม่มากกว่าวันที่สิ้นสุด',
                'RANGE_TOO_LONG' => 'เลือกช่วงพยากรณ์ได้ไม่เกิน 2 ปี (730 วัน)',
                'START_DATE_INVALID' => 'วันที่เริ่มต้นไม่ถูกต้อง',
                'END_DATE_INVALID' => 'วันที่สิ้นสุดไม่ถูกต้อง',
                default => 'ช่วงวันที่ไม่ถูกต้อง',
            };
            $this->addError('range', $rangeError);
        } catch (\Throwable) {
            $readError = 'โหลดพยากรณ์กระแสเงินสดไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }

        $rangeLabel = match ($range) {
            '90d' => '90 วันข้างหน้า',
            'custom' => $forecast !== null
                ? Satang::thaiDate($forecast['startDate']).' – '.Satang::thaiDate($forecast['endDate'])
                : 'กำหนดเอง',
            default => '30 วันข้างหน้า',
        };

        return view('livewire.ledger.cashflow', [
            'tenant' => $tenant,
            'range' => $range,
            'rangeLabel' => $rangeLabel,
            'forecast' => $forecast,
            'svg' => $svg,
            'readError' => $readError,
            'rangeError' => $rangeError,
            'satang' => Satang::class,
        ]);
    }
}
