@php
    // Named store-busy, not errors.503: the framework uses errors.503 for maintenance mode and abort(503).
    $message ??= 'ระบบไม่ว่างชั่วคราว ลองใหม่อีกครั้ง';
    $outcome ??= 'not_done';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data x-bind:class="$flux.dark ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ระบบไม่ว่างชั่วคราว · เสมียน</title>
    @fonts
    @vite('resources/css/app.css')
    @fluxAppearance
</head>
<body class="flex min-h-screen items-center justify-center bg-surface-base font-sans text-body leading-[1.65] text-text-primary antialiased">
    <main class="w-full max-w-md px-4 py-10 text-center" data-testid="error-503">
        <div class="mb-6 text-2xl font-semibold">เสมียน</div>
        <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
            <div class="flex flex-col items-center gap-3">
                <flux:heading size="lg" level="1">ระบบไม่ว่างชั่วคราว</flux:heading>
                <flux:text data-testid="error-503-message" data-outcome="{{ $outcome }}">{{ $message }}</flux:text>
                <flux:button variant="primary" :href="url('/')" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 mt-2 min-h-11 lg:min-h-10" data-testid="error-503-action">กลับไปหน้าแรก</flux:button>
            </div>
        </flux:card>
    </main>
    @fluxScripts
</body>
</html>
