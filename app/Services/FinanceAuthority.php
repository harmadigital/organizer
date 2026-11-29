<?php

namespace App\Services;

use App\Enums\EventAbility;
use App\Models\Event;
use App\Models\User;

/**
 * Who sees and who keeps the event money.
 *
 * Every active committee member (or EventView holder) sees the budget, income and expenses.
 * Only FinanceManage held for the whole event keeps them while the event is editable: by
 * default the core team (Ketua, Wakil Ketua, Sekretaris, Bendahara), not the Pengawas.
 */
class FinanceAuthority
{
    public function __construct(private EventAccess $access) {}

    public function canView(User $user, Event $event): bool
    {
        $permissions = $this->access->for($user, $event);

        return $permissions->isActiveMember() || $permissions->has(EventAbility::EventView);
    }

    public function canManage(User $user, Event $event): bool
    {
        return $event->isEditable() && $this->access->for($user, $event)->has(EventAbility::FinanceManage);
    }
}
