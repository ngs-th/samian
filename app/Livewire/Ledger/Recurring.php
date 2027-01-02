<?php

namespace App\Livewire\Ledger;

use App\Domain\Ledger\CounterpartyLedger;
use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\RecurringBillGenerator;
use App\Domain\Ledger\RecurringSchedule;
use App\Domain\Ledger\RecurringScheduleLedger;
use App\Domain\Ledger\Satang;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use App\Livewire\Concerns\StaleGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * W-09 /t/{tenant}/recurring: monthly and end-of-month recurring expense
 * schedules in integer satang, active toggle, next due date preview and an
 * idempotent manual period trigger (E02-REQ-07, 08, 09).
 */
final class Recurring extends Component
{
    use StaleGuard;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $formOpen = false;

    public string $form_name = '';

    public string $form_amount = '';

    public string $form_repeat_mode = 'day';

    public string $form_day_of_month = '1';

    public string $form_counterparty_id = '';

    public string $contactQuery = '';

    public ?string $saved_message = null;

    public ?string $error_message = null;

    public bool $generating = false;

    public function mount(): void
    {
        $this->form_day_of_month = '1';
    }

    public function updatedFormRepeatMode(): void
    {
        $this->resetValidation();
    }

    public function openCreate(): void
    {
        if (! $this->writable()) {
            return;
        }
        $this->resetValidation();
        $this->editingId = null;
        $this->form_name = '';
        $this->form_amount = '';
        $this->form_repeat_mode = 'day';
        $this->form_day_of_month = '1';
        $this->form_counterparty_id = '';
        $this->contactQuery = '';
        $this->error_message = null;
        $this->formOpen = true;
        $this->dispatch('modal-show', name: 'recurring-form');
    }

    public function openEdit(int $id, RecurringScheduleLedger $schedules): void
    {
        if (! $this->writable()) {
            return;
        }
        $this->resetValidation();
        $schedule = $schedules->find($id);
        if ($schedule === null) {
            return;
        }
        $this->editingId = $id;
        $this->form_name = $schedule->name;
        $this->form_amount = Satang::toDecimalString($schedule->amountSatang);
        $this->form_repeat_mode = $schedule->isEndOfMonth ? 'end_of_month' : 'day';
        $this->form_day_of_month = (string) $schedule->dayOfMonth;
        $this->form_counterparty_id = (string) ($schedule->counterpartyId ?? '');
        $this->contactQuery = '';
        $this->error_message = null;
        $this->formOpen = true;
        $this->dispatch('modal-show', name: 'recurring-form');
    }

    public function toggle(int $id, bool $active, RecurringScheduleLedger $schedules): void
    {
        if (! $this->writable()) {
            return;
        }
        $this->resetValidation();
        $this->error_message = null;
        try {
            $schedule = $schedules->toggle($id, $active);
            $this->saved_message = ($schedule->active ? 'เปิดใช้งาน' : 'ปิดใช้งาน').' '.$schedule->name.' แล้ว';
        } catch (LedgerRejectedException $e) {
            $this->error_message = $e->getMessage();
        }
    }

    public function submitForm(RecurringScheduleLedger $schedules): void
    {
        $this->resetValidation();
        if (! $this->formOpen || ! $this->writable()) {
            return;
        }

        $input = [
            'name' => $this->form_name,
            'amount' => $this->form_amount,
            'repeat_mode' => $this->form_repeat_mode,
            'day_of_month' => $this->form_day_of_month,
            'counterparty_id' => $this->form_counterparty_id,
        ];

        $wasEditing = $this->editingId !== null;
        try {
            $schedule = $wasEditing
                ? $schedules->update($this->editingId, $input)
                : $schedules->create($input);
        } catch (LedgerRejectedException $e) {
            $field = $this->errorField($e->reason);
            $this->addError($field, $e->getMessage());
            $this->error_message = null;
            $this->dispatch('recurring-invalid', field: $field);

            return;
        } catch (UniqueConstraintViolationException) {
            $this->addError('form_name', 'ชื่อบิลประจำนี้มีอยู่แล้วในบัญชี กรุณาใช้ชื่ออื่น');
            $this->error_message = null;
            $this->dispatch('recurring-invalid', field: 'form_name');

            return;
        }

        $this->formOpen = false;
        $this->editingId = null;
        $this->dispatch('modal-close', name: 'recurring-form');
        $this->saved_message = ($wasEditing ? 'แก้ไข' : 'เพิ่ม').'บิลประจำ '.$schedule->name.' แล้ว';
    }

    public function generateThisMonth(RecurringBillGenerator $generator): void
    {
        if (! $this->writable() || $this->generating) {
            return;
        }
        $tenant = app(TenantContext::class)->current();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->generating = true;
        $this->error_message = null;
        try {
            $now = now()->timezone('Asia/Bangkok');
            $result = $generator->generate($tenant, (int) $now->format('Y'), (int) $now->format('n'));
            $months = [1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.', 5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.', 9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.'];
            $monthLabel = $months[(int) $now->format('n')].' '.((int) $now->format('Y') + 543);
            $this->saved_message = $result['created'] > 0
                ? 'สร้างรายการรอจ่ายเดือน '.$monthLabel.' แล้ว '.$result['created'].' รายการ'.($result['skipped'] > 0 ? ' (ข้าม '.$result['skipped'].' รายการที่มีอยู่แล้ว)' : '')
                : 'รายการของเดือน '.$monthLabel.' ถูกสร้างครบแล้ว ไม่มีการสร้างซ้ำ';
        } catch (\Throwable) {
            $this->error_message = 'สร้างงวดไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        } finally {
            $this->generating = false;
        }
    }

    public function dismissMessage(): void
    {
        $this->saved_message = null;
        $this->error_message = null;
    }

    private function errorField(string $reason): string
    {
        return match (true) {
            str_starts_with($reason, 'RECURRING_NAME') => 'form_name',
            str_starts_with($reason, 'RECURRING_AMOUNT') => 'form_amount',
            str_starts_with($reason, 'RECURRING_DAY') => 'form_day_of_month',
            str_starts_with($reason, 'RECURRING_MODE') => 'form_repeat_mode',
            str_starts_with($reason, 'COUNTERPARTY_') => 'form_counterparty_id',
            default => 'form',
        };
    }

    private function writable(): bool
    {
        return app(RecurringScheduleLedger::class)->writable();
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $readError = null;
        $schedules = [];
        $counterparties = [];
        $contactCount = 0;
        $writable = false;

        try {
            $ledger = app(RecurringScheduleLedger::class);
            $writable = $ledger->writable();
            $schedules = $ledger->all();
            if ($writable && $this->formOpen) {
                $counterparties = app(CounterpartyLedger::class)->active();
                $contactCount = count($counterparties);
                // Keep an archived counterparty visible when it is already
                // linked to the schedule being edited (F03).
                $editingSchedule = array_values(array_filter($schedules, fn ($s): bool => $s->id === $this->editingId))[0] ?? null;
                if ($editingSchedule?->counterpartyId !== null
                    && ! in_array($editingSchedule->counterpartyId, array_map(static fn ($c): int => $c->id, $counterparties), true)) {
                    $archived = app(CounterpartyLedger::class)->find($editingSchedule->counterpartyId);
                    if ($archived?->isArchived()) {
                        $counterparties[] = $archived;
                    }
                }
                if (count($counterparties) > 20 && trim($this->contactQuery) !== '') {
                    $counterparties = array_values(array_filter(
                        $counterparties,
                        fn ($c): bool => (string) $c->id === $this->form_counterparty_id
                            || str_contains(mb_strtolower($c->name), mb_strtolower(trim($this->contactQuery))),
                    ));
                }
            }
        } catch (\Throwable) {
            $readError = 'โหลดรายการไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ';
        }
        $writable = $writable && $readError === null;
        $today = now()->timezone('Asia/Bangkok')->toDateString();
        $preview = null;
        if ($this->formOpen) {
            $isEnd = $this->form_repeat_mode === 'end_of_month';
            $day = ctype_digit(trim($this->form_day_of_month)) ? (int) trim($this->form_day_of_month) : 0;
            if ($isEnd || ($day >= 1 && $day <= 31)) {
                $preview = (new RecurringSchedule(
                    name: 'preview',
                    amountSatang: 100,
                    isEndOfMonth: $isEnd,
                    dayOfMonth: $isEnd ? 1 : $day,
                ))->nextDueDate($today);
            }
        }

        return view('livewire.ledger.recurring', [
            'tenant' => $tenant,
            'today' => $today,
            'writable' => $writable,
            'readError' => $readError,
            'schedules' => $schedules,
            'counterparties' => $counterparties,
            'contactCount' => $contactCount,
            'editing' => $this->editingId !== null
                ? (array_values(array_filter($schedules, fn ($s): bool => $s->id === $this->editingId))[0] ?? null)
                : null,
            'activeCount' => count(array_filter($schedules, static fn (RecurringSchedule $s): bool => $s->active)),
            'monthlyTotalSatang' => array_sum(array_map(
                static fn (RecurringSchedule $s): int => $s->active ? $s->amountSatang : 0,
                $schedules,
            )),
            'previewNextDue' => $preview,
            'satang' => Satang::class,
        ]);
    }
}
