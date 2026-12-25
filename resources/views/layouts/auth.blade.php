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
<body class="flex min-h-screen items-center justify-center bg-surface-base font-sans text-body leading-[1.65] text-text-primary antialiased">
    <div class="w-full max-w-sm px-4 py-10">
        <div class="mb-6 text-center">
            <div class="text-2xl font-semibold text-text-primary">เสมียน</div>
            <div class="mt-1 text-sm text-text-secondary">สมุดบัญชีที่ AI ช่วยจด แต่คุณเป็นคนเซ็น</div>
        </div>
        {{ $slot }}
    </div>
    @fluxScripts
</body>
</html>
