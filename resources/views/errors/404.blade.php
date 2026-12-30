@php
    $activeWorkspace = null;

    try {
        if (auth()->check() && request()->hasSession()) {
            $activeWorkspace = app(\App\Domain\Tenant\Support\WorkspaceEntryResolver::class)->verifiedActiveSession(
                (int) auth()->id(),
                request()->session()->get('tenant_id'),
                request()->session()->get('tenant_owner_id'),
                request()->session()->get('tenant_switch_epoch'),
            );
        }
    } catch (\Throwable) {
        $activeWorkspace = null;
    }

    $actionUrl = $activeWorkspace !== null
        ? route('tenant.overview', ['tenant' => $activeWorkspace->id])
        : (auth()->check() ? route('workspace.choose') : route('login'));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data x-bind:class="$flux.dark ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ไม่พบหน้านี้ · เสมียน</title>
    @fonts
    @vite('resources/css/app.css')
    @fluxAppearance
</head>
<body class="flex min-h-screen items-center justify-center bg-surface-base font-sans text-body leading-[1.65] text-text-primary antialiased">
    <main class="w-full max-w-md px-4 py-10 text-center" data-testid="error-404">
        <div class="mb-6 text-2xl font-semibold">เสมียน</div>
        <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
            <div class="flex flex-col items-center gap-3">
                <flux:heading size="lg" level="1">ไม่พบหน้านี้ในบัญชีนี้</flux:heading>
                @if ($activeWorkspace !== null)
                    <flux:text data-testid="error-404-active">คุณกำลังใช้ {{ $activeWorkspace->badgeLabel() }} ถ้าหน้านี้อยู่ในอีกบัญชีของคุณ ให้สลับบัญชีก่อน</flux:text>
                @endif
                <flux:button variant="primary" :href="$actionUrl" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 mt-2" data-testid="error-404-action">ไปหน้าภาพรวม</flux:button>
            </div>
        </flux:card>
    </main>
    @fluxScripts
</body>
</html>
