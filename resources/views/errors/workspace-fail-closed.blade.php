<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>เปิดบัญชีที่ใช้ล่าสุดไม่ได้ · เสมียน</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="flex min-h-screen items-center justify-center bg-[#f9fafb] px-4 py-10 text-[15px] text-[#1f2937] dark:bg-[#0f0f0f] dark:text-[#cccccc]">
    <main class="w-full max-w-md rounded-xl border border-[#e5e2dd] bg-white p-6 dark:border-[#262626] dark:bg-[#141414]" data-testid="workspace-fail-closed">
        <h1 class="text-base font-medium text-[#1f2937] dark:text-white">เปิดบัญชีที่ใช้ล่าสุดไม่ได้</h1>
        <p class="mt-2 text-sm text-[#5c5c5c] dark:text-[#cccccc]">
            ระบบยังเปิดบัญชีนี้ไม่ได้ จึงยังไม่เลือกบัญชีอื่นให้อัตโนมัติ กรุณาออกจากระบบแล้วเข้าสู่ระบบใหม่
        </p>
        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <flux:button type="submit" variant="outline">ออกจากระบบ</flux:button>
        </form>
    </main>
</body>
</html>
