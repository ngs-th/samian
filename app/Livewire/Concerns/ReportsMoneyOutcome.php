<?php

namespace App\Livewire\Concerns;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\LedgerWriter;
use App\Domain\Ledger\WriteRequests;
use App\Domain\Tenant\Support\TenantContext;
use Closure;
use Flux\Flux;

trait ReportsMoneyOutcome
{
    private function issueRequest(): string
    {
        return 'tx-'.bin2hex(random_bytes(16));
    }

    /** Only the caller's signed form can authorize a new write. Never infer a result from a thrown error. */
    private function writeMoney(mixed $id, string &$issued, Closure $prepare, Closure $write, Closure $field): bool
    {
        $this->resetValidation();
        if (! WriteRequests::valid($id)) {
            $this->addError($field('REQUEST_ID_INVALID'), 'รหัสคำขอไม่ถูกต้อง');

            return false;
        }
        $tenant = app(TenantContext::class)->current();
        $requests = app(WriteRequests::class);
        $matches = hash_equals($issued, $id);
        $hash = null;
        $error = null;
        try {
            $result = $requests->resolve($tenant, $id);
            try {
                $payload = $prepare();
                $hash = LedgerWriter::payloadHash($payload);
                if (! $matches) {
                    throw new LedgerRejectedException('REQUEST_ID_MISMATCH', 'รหัสคำขอไม่ตรงกับฟอร์ม กรุณาเปิดฟอร์มใหม่');
                }
                if ($result['status'] === 'not_found') {
                    $write($payload);
                    $result = $requests->resolve($tenant, $id);
                }
            } catch (LedgerRejectedException $e) {
                if ($e->reason === 'REQUEST_STATE_UNREADABLE') {
                    return false;
                }
                // The writer has rolled back. Serialize the refusal against any other copy of the POST.
                $error = $e;
                $result = $requests->resolve($tenant, $id, true);
            }
        } catch (LedgerRejectedException) {
            return false;
        }

        $identity = ['tenant_id' => $tenant->id, 'request_id' => $id];
        if ($result['status'] === 'recorded') {
            $same = $hash !== null && hash_equals($result['hash'], $hash);
            $this->dispatch($same ? 'money-recorded' : 'money-already-recorded', ...$identity,
                operation: $result['operation'], recorded_at: $result['recorded_at']);
            if ($matches) {
                $issued = '';
            }
            if ($same && $matches) {
                $time = now()->parse($result['recorded_at'])->timezone('Asia/Bangkok');
                Flux::toast('บันทึกเข้าบัญชี '.$tenant->badgeLabel().' แล้ว เมื่อ '.$time->format($time->isToday() ? 'H:i' : 'd/m/Y H:i'), variant: 'success');
            }

            return $matches && $same;
        }
        if ($result['status'] !== 'closed') {
            return false;
        }
        $refused = $result['inserted'] ?? false;
        $reason = $refused ? $error->getMessage() : 'คำขอก่อนหน้านี้ไม่ได้บันทึก ตรวจข้อมูลแล้วกดบันทึกอีกครั้ง';
        if ($matches) {
            $issued = $this->issueRequest();
            $this->addError($field($refused ? $error->reason : 'REQUEST_CLOSED'), $reason);
        }
        $this->dispatch($refused ? 'money-refused' : 'money-closed', ...$identity, reason: $reason);

        return false;
    }
}
