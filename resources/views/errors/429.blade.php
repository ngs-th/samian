<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data x-bind:class="$flux.dark ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ลองหลายครั้งเกินไป · เสมียน</title>
    @fonts
    @vite('resources/css/app.css')
    @fluxAppearance
</head>
<body class="flex min-h-screen items-center justify-center bg-[#f9fafb] font-sans text-[15px] leading-[1.65] text-[#1f2937] antialiased dark:bg-[#0f0f0f] dark:text-[#cccccc]">
    <main class="w-full max-w-md px-4 py-10 text-center" data-testid="error-429">
        <div class="mb-6 text-2xl font-semibold">เสมียน</div>
        <flux:card>
            <div class="flex flex-col items-center gap-3">
                <flux:heading size="lg" level="1">ลองหลายครั้งเกินไป</flux:heading>
                <flux:text data-testid="error-429-message">ลองใหม่ภายหลัง</flux:text>
                <flux:button variant="primary" :href="url('/')" class="mt-2" data-testid="error-429-action">กลับไปหน้าแรก</flux:button>
            </div>
        </flux:card>
    </main>
    @fluxScripts
</body>
</html>
