<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>เปิดบัญชีที่ใช้ล่าสุดไม่ได้ · เสมียน</title>
    @fonts
    @vite('resources/css/app.css')
    @fluxAppearance
</head>
<body class="flex min-h-screen items-center justify-center bg-surface-base px-4 py-10 text-body text-text-primary">
    <main class="w-full max-w-md rounded-xl border border-border-subtle bg-surface-raised p-6" data-testid="workspace-fail-closed">
        <h1 class="font-display text-base font-medium text-text-primary">เปิดบัญชีที่ใช้ล่าสุดไม่ได้</h1>
        @if ($brokenSession ?? false)
            <p class="mt-2">ข้อมูลการเข้าสู่ระบบไม่สมบูรณ์ กรุณาออกจากระบบแล้วเข้าสู่ระบบใหม่</p>
        @else
            <p class="mt-2">เปิดบัญชีนี้ไม่ได้ในขณะนี้ ลองอีกครั้งหรือเลือกบัญชีที่ต้องการใช้</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <flux:button variant="primary" :href="route('home')" class="min-h-11 h-auto! whitespace-normal!">ลองอีกครั้ง</flux:button>
                <flux:button variant="outline" :href="route('workspace.choose')" class="min-h-11 h-auto! border-border-control! whitespace-normal!">เลือกบัญชี</flux:button>
            </div>
        @endif
        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <flux:button type="submit" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!">ออกจากระบบ</flux:button>
        </form>
    </main>
    @fluxScripts
</body>
</html>
