<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data x-bind:class="$flux.dark ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'เสมียน' }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
</head>
<body class="flex min-h-screen items-center justify-center bg-[#f9fafb] font-sans text-[15px] leading-[1.65] text-[#1f2937] antialiased dark:bg-[#0f0f0f] dark:text-[#cccccc]">
    <div class="w-full max-w-sm px-4 py-10">
        <div class="mb-6 text-center">
            <div class="text-2xl font-semibold text-[#1f2937] dark:text-[#cccccc]">เสมียน</div>
            <div class="mt-1 text-sm text-[#6b7280] dark:text-[#888888]">สมุดบัญชีที่ AI ช่วยจด แต่คุณเป็นคนเซ็น</div>
        </div>
        {{ $slot }}
    </div>
    @fluxScripts
</body>
</html>
