<?php

namespace App\Http\Controllers;

use App\Domain\Export\TenantExport;
use App\Domain\Tenant\Support\TenantContext;
use App\Domain\Tenant\Tenant;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Downloads one ready export ZIP for the verified tenant only. The tenant is
 * resolved and ownership-checked by ResolveTenant before this controller runs;
 * a reference that belongs to another tenant is not found in this tenant's
 * export directory and returns the generic tenant 404.
 */
final class TenantExportDownloadController extends Controller
{
    public function __invoke(Request $request, TenantExport $exports): Response
    {
        $tenant = app(TenantContext::class)->current();
        $reference = (string) $request->route('reference');

        if (! $tenant instanceof Tenant) {
            throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        $zipPath = $exports->zipPath($tenant, $reference);
        if ($zipPath === null) {
            throw new NotFoundHttpException(message: 'ไม่พบหน้านี้ในบัญชีนี้');
        }

        return response()->download(
            $zipPath,
            'samian-export-'.$tenant->type.'-'.$reference.'.zip',
            ['Content-Type' => 'application/zip', 'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
