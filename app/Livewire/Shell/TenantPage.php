<?php

namespace App\Livewire\Shell;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use App\Livewire\Concerns\ShellLayoutData;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TenantPage extends Component
{
    use ShellLayoutData;

    #[Locked]
    public string $page = 'overview';

    public function mount(string $page = 'overview'): void
    {
        if (! Navigation::page($page)) {
            abort(404, 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        $tenant = app(TenantContext::class)->current();

        if ($tenant instanceof Tenant) {
            try {
                $onboarded = app(TenantLedger::class)->isOnboarded();
            } catch (LedgerRejectedException) {
                throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
            }

            if (! $onboarded) {
                $this->redirectRoute('tenant.onboarding', ['tenant' => $tenant->id]);

                return;
            }
        }

        $this->page = $page;
    }

    public function render(): View
    {
        $tenant = app(TenantContext::class)->current();
        $meta = Navigation::page($this->page);

        if (! $tenant instanceof Tenant || $tenant->id === '' || ! $meta) {
            abort(404, 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        return view('livewire.shell.page', [
            'tenant' => $tenant,
            'pageKey' => $this->page,
            'meta' => $meta,
        ])->layout('layouts.app', array_merge([
            'title' => $tenant->titlePrefix().' '.$meta['title'].' · เสมียน',
            'tenant' => $tenant,
            'currentPage' => $this->page,
            'meta' => $meta,
        ], $this->shellLayoutData($tenant)));
    }
}
