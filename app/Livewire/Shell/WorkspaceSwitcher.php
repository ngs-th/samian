<?php

namespace App\Livewire\Shell;

use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Support\WorkspaceMenu;
use App\Domain\Tenant\Tenant;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * W-24 workspace switcher pieces used by the app shell: the desktop
 * flux:dropdown trigger/menu and the mobile flyout destination actions.
 * Switching happens through native POST forms (no Livewire round-trip) so the
 * browser always performs a full-page reload into the target workspace.
 */
final class WorkspaceSwitcher extends Component
{
    #[Locked]
    public string $view = 'desktop';

    public function mount(string $view = 'desktop'): void
    {
        $this->view = $view === 'mobile-actions' ? 'mobile-actions' : 'desktop';
    }

    public function render(WorkspaceMenu $menu): View
    {
        $tenant = app(TenantContext::class)->current();
        $ownerId = (int) auth()->id();

        $data = $tenant instanceof Tenant && $ownerId > 0
            ? $menu->for($tenant, $ownerId)
            : ['destinations' => [], 'missing_type' => null, 'add_label' => null, 'add_title' => null];

        return view('livewire.shell.workspace-switcher', [
            'tenant' => $tenant,
            'destinations' => $data['destinations'],
            'addLabel' => $data['add_label'],
            'addTitle' => $data['add_title'],
            'missingType' => $data['missing_type'],
            'email' => auth()->user()?->email ?? '',
        ]);
    }
}
