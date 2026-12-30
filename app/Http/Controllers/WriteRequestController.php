<?php

namespace App\Http\Controllers;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Ledger\WriteRequests;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Exceptions\InvalidTenantState;
use App\Domain\Tenant\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class WriteRequestController extends Controller
{
    public function __invoke(Request $request, TenantRegistry $registry, TenantDatabaseProvisioner $provisioner, WriteRequests $requests): JsonResponse
    {
        $owner = (int) $request->user()->getAuthIdentifier();
        $id = $request->input('tenant_id');
        $missing = response()->json(['code' => 'TENANT_NOT_FOUND'], 404);
        try {
            if (! is_string($id) || ! Str::isUuid($id) || ! ($target = $registry->find($id))) {
                return $missing;
            }
            $tenant = $provisioner->resolveFor($target, $owner);
        } catch (InvalidTenantState $e) {
            return in_array($e->reason, ['TENANT_NOT_FOUND', 'TENANT_OWNER_MISMATCH'], true)
                ? $missing : response()->json(['code' => 'TENANT_UNAVAILABLE'], 503);
        }
        $key = $request->input('request_id');
        if (! WriteRequests::valid($key)) {
            return response()->json(['code' => 'REQUEST_ID_INVALID'], 422);
        }
        $close = $request->routeIs('write-requests.close');
        try {
            $result = $requests->resolve($tenant, $key, $close, $owner);
        } catch (LedgerRejectedException $e) {
            return response()->json(['code' => $e->reason], 422);
        }
        if ($close && $result['status'] === 'not_found') {
            return response()->json(['code' => 'TENANT_NOT_WRITABLE'], 403);
        }

        return response()->json(Arr::only($result, ['status', 'operation', 'recorded_at', 'can_write']));
    }

    public function recent(TenantContext $context, WriteRequests $requests): JsonResponse
    {
        return response()->json($requests->recent($context->current()), 200, ['Cache-Control' => 'no-store']);
    }
}
