<?php

namespace App\Livewire\Concerns;

use App\Domain\Tenant\Support\WorkspaceMenu;
use App\Domain\Tenant\Tenant;
use Illuminate\Http\Request;

/**
 * Shared app-shell layout data for workspace switching: POST-switch toast,
 * server-validated switch failure callout with retry target, and the stale-tab
 * marker when a stale full-page POST was rejected and redirected back.
 */
trait ShellLayoutData
{
    /**
     * @return array<string, mixed>
     */
    protected function shellLayoutData(Tenant $tenant): array
    {
        $request = app(Request::class);
        $toast = null;
        $switchError = null;
        $retryTarget = '';
        $retryLabel = '';
        $stale = false;
        $staleWrite = false;
        $staleOldLabel = '';

        if ($request instanceof Request) {
            if ((string) $request->query('switched', '') === '1') {
                $toast = 'ตอนนี้อยู่ในบัญชี '.$tenant->badgeLabel();
            }

            $flashError = $request->session()->get('workspace_switch_error');
            if (is_string($flashError) && $flashError !== '') {
                $switchError = $flashError;
                $retryTarget = (string) $request->session()->get('workspace_switch_retry_target', '');
                $retryLabel = (string) $request->session()->get('workspace_switch_retry_label', '');
            }

            if ((string) $request->query('stale', '') === '1') {
                $stale = true;
                $staleWrite = (string) $request->query('stale_write', '') === '1';
                $staleOldLabel = (string) $request->session()->get('workspace_stale_old_label', '');
                if ($staleOldLabel === '') {
                    $staleOldLabel = $tenant->badgeLabel();
                }
            }
        }

        $menu = app(WorkspaceMenu::class);
        $missingType = $menu->for($tenant, (int) auth()->id())['missing_type'];

        return [
            'workspaceToast' => $toast,
            'workspaceSwitchError' => $switchError,
            'workspaceRetryTarget' => $retryTarget,
            'workspaceRetryLabel' => $retryLabel,
            'workspaceMissingType' => $missingType,
            'workspaceStaleOnLoad' => $stale,
            'workspaceStaleWrite' => $staleWrite,
            'workspaceStaleOldLabel' => $staleOldLabel,
        ];
    }
}
