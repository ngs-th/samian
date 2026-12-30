<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>เปิดบัญชีที่ใช้ล่าสุดไม่ได้ · เสมียน</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="flex min-h-screen items-center justify-center bg-surface-base px-4 py-10 text-body text-text-primary">
    <main class="w-full max-w-md rounded-xl border border-border-subtle bg-surface-raised p-6" data-testid="workspace-fail-closed">
        <h1 class="font-display text-base font-medium text-text-primary">เปิดบัญชีที่ใช้ล่าสุดไม่ได้</h1>
        <p class="mt-2 text-sm text-text-primary">
            ระบบยังเปิดบัญชีนี้ไม่ได้ในขณะนี้ กรุณาลองเปิดหน้านี้อีกครั้งภายหลัง
        </p>
        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <flux:button type="submit" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!">ออกจากระบบ</flux:button>
        </form>
    </main>
</body>
</html>
