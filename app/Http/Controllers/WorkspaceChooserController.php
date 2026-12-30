<?php

namespace App\Http\Controllers;

use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\WorkspaceSwitchFailed;
use App\Domain\Tenant\Exceptions\WorkspaceTargetNotFound;
use App\Domain\Tenant\Support\WorkspaceSwitchService;
use App\Domain\Tenant\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * W-26 workspace chooser (E01-REQ-28, ux-spec §8): the neutral equal-weight
 * page shown when a fresh login or `/` has two owned workspaces and no valid
 * last_tenant_id. No top workspace stripe, no pre-selection, no balances or
 * counts. Choosing submits POST + CSRF; ownership and readiness are verified
 * server-side through WorkspaceSwitchService before the session and
 * users.last_tenant_id are updated and the browser does a full-page redirect
 * to the chosen workspace.
 */
final class WorkspaceChooserController extends Controller
{
    public function show(Request $request, TenantRegistry $registry): View
    {
        $ownerId = (int) auth()->id();
        $workspaces = $this->ordered($registry->forOwner($ownerId));
        $callout = $request->session()->pull('workspace_chooser_callout');

        if ($callout) {
            $failedId = $request->session()->pull('workspace_chooser_failed_id', auth()->user()->last_tenant_id);
            $failed = collect($workspaces)->first(fn (Tenant $item) => $item->id === $failedId);
            $callout = 'เปิด'.($failed ? 'บัญชี '.$failed->badgeLabel() : 'บัญชีที่ใช้ล่าสุด').' ไม่ได้ '
                .(count($workspaces) > 1 ? 'ลองเลือกบัญชีอื่นหรือลองใหม่อีกครั้ง' : 'ลองใหม่อีกครั้ง');
        }

        return view('layouts.auth', [
            'title' => 'เลือกบัญชี · เสมียน',
            'slot' => new HtmlString(view('workspace.choose', [
                'workspaces' => $workspaces,
                'callout' => is_string($callout) && $callout !== '' ? $callout : null,
            ])->render()),
        ]);
    }

    public function select(Request $request, WorkspaceSwitchService $switcher): RedirectResponse
    {
        $ownerId = (int) auth()->id();
        // Arrays or other non-string input never reach a string cast (E01-REQ-36).
        $raw = $request->input('target');
        $targetId = is_string($raw) ? trim($raw) : '';

        try {
            $result = $switcher->switchTo($request, $ownerId, $targetId);
        } catch (WorkspaceTargetNotFound) {
            throw new NotFoundHttpException('ไม่พบหน้านี้ในบัญชีนี้');
        } catch (WorkspaceSwitchFailed) {
            $request->session()->flash('workspace_chooser_callout', 'เปิดบัญชีนี้ไม่ได้');
            $request->session()->flash('workspace_chooser_failed_id', $targetId);

            return redirect()->route('workspace.choose');
        }

        $target = $result['tenant'];
        $params = ['tenant' => $target->id, 'switched' => 1];

        if (! $result['onboarded']) {
            $params['step'] = 2;
        }

        return redirect()->route($result['onboarded'] ? 'tenant.overview' : 'tenant.onboarding', $params);
    }

    /**
     * Fixed order: Personal first, then Company (ux-spec §8). Ties keep
     * registry order so future N-subaccount lists stay stable (ADR-0004).
     *
     * @param  list<Tenant>  $workspaces
     * @return list<Tenant>
     */
    private function ordered(array $workspaces): array
    {
        $workspaces = array_values(array_filter($workspaces, fn (Tenant $t): bool => $t->status !== 'exported'));
        $rank = ['personal' => 0, 'company' => 1];

        usort($workspaces, fn (Tenant $a, Tenant $b): int => ($rank[$a->type] ?? 9) <=> ($rank[$b->type] ?? 9));

        return $workspaces;
    }
}
