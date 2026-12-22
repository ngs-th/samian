<div data-testid="ws-choose-page">
    <flux:card>
        <div class="flex flex-col gap-4">
            <flux:heading size="lg" level="1" class="text-center" data-testid="ws-choose-title">เข้าใช้บัญชีไหน</flux:heading>

            @if ($callout !== null)
                <flux:callout icon="information-circle" variant="secondary" data-testid="ws-choose-callout">
                    <flux:text size="sm">{{ $callout }}</flux:text>
                </flux:callout>
            @endif

            @if ($workspaces === [])
                <flux:text size="sm" class="text-center">ยังไม่มีบัญชีที่ใช้งานได้</flux:text>
            @else
                <div class="flex flex-col gap-3" data-testid="ws-choose-list">
                    @foreach ($workspaces as $workspace)
                        <form method="POST" action="{{ route('workspace.choose.select') }}" data-testid="ws-choose-form-{{ $workspace->type }}">
                            @csrf
                            <input type="hidden" name="target" value="{{ $workspace->id }}">
                            <button
                                type="submit"
                                class="flex h-auto min-h-12 w-full min-w-0 items-center justify-between gap-3 whitespace-normal rounded-lg border border-zinc-200 bg-white px-3 py-2 text-start text-sm font-medium text-zinc-800 shadow-xs hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-700 dark:text-white dark:hover:bg-zinc-600/75"
                                data-testid="ws-choose-item"
                                data-target-id="{{ $workspace->id }}"
                                data-workspace-type="{{ $workspace->type }}"
                                aria-label="เข้าใช้ {{ $workspace->badgeLabel() }}"
                            >
                                <span class="flex min-w-0 flex-1 items-center gap-2 text-start">
                                    <span class="inline-block size-2 shrink-0 rounded-full" style="background-color: {{ $workspace->accentColor() }}" aria-hidden="true"></span>
                                    <flux:icon name="{{ $workspace->icon() }}" variant="outline" class="size-5 shrink-0" aria-hidden="true" />
                                    <span class="min-w-0 break-words font-medium" data-testid="ws-choose-label">{{ $workspace->badgeLabel() }}</span>
                                </span>
                                <flux:icon name="chevron-right" variant="micro" class="size-3.5 shrink-0" aria-hidden="true" />
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('logout') }}" class="text-center">
                @csrf
                <flux:button type="submit" variant="ghost" data-testid="ws-choose-logout">ออกจากระบบ</flux:button>
            </form>
        </div>
    </flux:card>
</div>
