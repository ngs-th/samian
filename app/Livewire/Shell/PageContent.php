<?php

namespace App\Livewire\Shell;

use App\Domain\Tenant\Support\TenantContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Lazy]
final class PageContent extends Component
{
    #[Locked]
    public string $pageKey = 'overview';

    #[Locked]
    public bool $open = false;

    public function mount(string $pageKey, bool $open = false): void
    {
        $this->pageKey = $pageKey;
        $this->open = $open;
    }

    public function placeholder(): View
    {
        return view('livewire.shell.page-content-placeholder');
    }

    public function render(): View
    {
        if (! app(TenantContext::class)->current()) {
            abort(404, 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        $meta = Navigation::page($this->pageKey) ?? Navigation::page('overview');

        return view('livewire.shell.page-content', ['meta' => $meta]);
    }
}
