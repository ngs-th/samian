<?php

namespace App\Domain\Tenant\Support;

use App\Domain\Ledger\TenantLedger;
use App\Domain\Tenant\Contracts\TenantDatabaseProvisioner;
use App\Domain\Tenant\Contracts\TenantRegistry;
use App\Domain\Tenant\Tenant;
use Throwable;

/**
 * Server-built data for the W-24 workspace switcher menu (owned workspaces
 * only, labels + status notes, never balances or record counts).
 */
final class WorkspaceMenu
{
    public function __construct(
        private readonly TenantRegistry $registry,
        private readonly TenantDatabaseProvisioner $provisioner,
        private readonly TenantLedger $ledger,
    ) {}

    /**
     * @return array{destinations: list<array<string, mixed>>, missing_type: ?string, add_label: ?string, add_title: ?string}
     */
    public function for(Tenant $current, int $ownerId): array
    {
        $all = $this->registry->forOwner($ownerId);
        $types = [];
        $destinations = [];

        foreach ($all as $tenant) {
            $types[$tenant->type] = true;

            if ($tenant->id === $current->id) {
                continue;
            }

            $verified = $tenant;
            $ready = true;

            try {
                $verified = $this->provisioner->resolveFor($tenant, $ownerId);
            } catch (Throwable) {
                $ready = false;
            }

            $note = null;

            if ($ready) {
                if ($verified->isSuspended()) {
                    $note = 'พักการใช้งาน';
                } elseif ($verified->status !== 'active' || $verified->readOnly()) {
                    $note = 'อ่านอย่างเดียว';
                } else {
                    try {
                        if (! $this->ledger->isOnboarded($verified)) {
                            $note = 'ตั้งค่าไม่เสร็จ';
                        }
                    } catch (Throwable) {
                    }
                }
            }

            $title = $verified->badgeLabel();
            $available = $ready && $verified->status !== 'exported';

            $destinations[] = [
                'id' => $tenant->id,
                'badge' => $title,
                'type' => $verified->type,
                'type_label' => $verified->typeLabel(),
                'name' => $verified->name,
                'icon' => $verified->icon(),
                'note' => $note,
                'ready' => $available,
                'unavailable_note' => $available ? null : ($verified->status === 'exported' ? 'ส่งออกแล้ว' : 'เปิดบัญชีนี้ไม่ได้'),
                'switch_label' => 'สลับไป '.$title,
            ];
        }

        $missing = ! isset($types['company'])
            ? 'company'
            : (! isset($types['personal']) ? 'personal' : null);

        return [
            'destinations' => $destinations,
            'missing_type' => $missing,
            'add_label' => match ($missing) {
                'company' => 'เพิ่มบัญชีบริษัท',
                'personal' => 'เพิ่มบัญชีส่วนตัว',
                default => null,
            },
            'add_title' => match ($missing) {
                'company' => 'เพิ่มบัญชีบริษัท',
                'personal' => 'เพิ่มบัญชีส่วนตัว',
                default => null,
            },
        ];
    }
}
