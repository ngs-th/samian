<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data x-bind:class="$flux.dark ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>ไม่พบหน้านี้ · เสมียน</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
</head>
<body class="flex min-h-screen items-center justify-center bg-[#f9fafb] font-sans text-[15px] leading-[1.65] text-[#1f2937] antialiased dark:bg-[#0f0f0f] dark:text-[#cccccc]">
    <main class="w-full max-w-md px-4 py-10 text-center">
        <div class="mb-6 text-2xl font-semibold">เสมียน</div>
        <flux:card>
            <div class="flex flex-col items-center gap-3">
                <flux:heading size="lg" level="1">ไม่พบหน้านี้ในบัญชีนี้</flux:heading>
                <flux:text>ลิงก์นี้อาจไม่ถูกต้อง หรืออยู่ในบัญชีอื่นที่คุณไม่ได้เข้าสู่ระบบไว้</flux:text>
                <flux:link href="{{ route('home') }}" class="mt-2">กลับไปยังบัญชีของฉัน</flux:link>
            </div>
        </flux:card>
    </main>
    @fluxScripts
</body>
</html>
