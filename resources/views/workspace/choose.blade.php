<main data-testid="ws-choose-page">
    <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg" level="1" class="text-center" data-testid="ws-choose-title">เข้าใช้บัญชีไหน</flux:heading>

            @if ($callout !== null)
                <flux:callout data-caution icon="exclamation-triangle" variant="warning" role="alert" data-testid="ws-choose-callout">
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
                            <flux:button
                                as="button"
                                type="submit"
                                variant="outline"
                                icon="{{ $workspace->icon() }}"
                                class="h-auto! min-h-12 min-w-0 w-full! whitespace-normal! wrap-anywhere px-3! gap-2! py-2 border-border-control! justify-start text-start [&>[data-flux-icon]]:mt-1"
                                data-testid="ws-choose-item"
                                data-target-id="{{ $workspace->id }}"
                                data-workspace-type="{{ $workspace->type }}"
                                aria-label="เข้าใช้ {{ $workspace->badgeLabel() }}"
                            >
                                <span class="flex min-w-0 flex-1 items-center gap-2 text-start">
                                    <span class="inline-block size-2 shrink-0 rounded-full" style="background-color: {{ $workspace->accentColor() }}" aria-hidden="true"></span>
                                    <span class="min-w-0 wrap-anywhere font-medium" data-testid="ws-choose-label">{{ $workspace->badgeLabel() }}</span>
                                </span>
                            </flux:button>
                        </form>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('logout') }}" class="text-center">
                @csrf
                <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 " type="submit" variant="ghost" data-testid="ws-choose-logout">ออกจากระบบ</flux:button>
            </form>
        </div>
    </flux:card>
</main>
