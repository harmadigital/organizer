<?php

namespace App\Services;

use App\Enums\EventAbility;
use App\Enums\EventPhase;
use App\Enums\EventStatus;
use App\Models\Division;
use App\Models\Event;
use App\Models\EventRoleAssignment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Closing an event: laporan seksi, evaluation and the LPJ.
 *
 * - Laporan seksi exist only from the evaluation phase on (Evaluasi & Penyelesaian, then
 *   Pelaporan & Arsip). One per top-level division; a sub-division reports in its parent's.
 * - A report is written by the people serving in that division (or below it) and by the core
 *   team that manages the work of the whole event, while the event can still be edited.
 * - The laporan per acara and the laporan umum (whole event) are written by that core team.
 * - The Penutupan tab and the LPJ are for every active committee member and the organization
 *   (EventView), in the evaluation phases and after the event is completed or archived.
 */
class CloseoutAuthority
{
    public function __construct(private EventAccess $access) {}

    public function isReporting(Event $event): bool
    {
        return in_array($event->phase, [EventPhase::Evaluation, EventPhase::Reporting], true);
    }

    public function canView(User $user, Event $event): bool
    {
        if (! $this->isReporting($event) && ! in_array($event->status, [EventStatus::Completed, EventStatus::Archived], true)) {
            return false;
        }

        $permissions = $this->access->for($user, $event);

        return $permissions->isActiveMember() || $permissions->has(EventAbility::EventView);
    }

    public function canWrite(User $user, Division $division): bool
    {
        $event = $division->event;

        if (! $event->isEditable() || ! $this->isReporting($event) || $division->parent_id !== null) {
            return false;
        }

        $permissions = $this->access->for($user, $event);

        if ($permissions->has(EventAbility::TaskManage)) {
            return true;
        }

        $membership = $permissions->membership;

        return $membership !== null
            && $membership->isActive()
            && $membership->activeAssignments()->whereIn('division_id', [$division->getKey(), ...$division->descendantIds()])->exists();
    }

    /**
     * The laporan acara and the laporan umum are written by the core team (TaskManage for the
     * whole event: Ketua, Wakil, Sekretaris, Bendahara), in the evaluation phase.
     */
    public function canWriteGlobal(User $user, Event $event): bool
    {
        return $event->isEditable()
            && $this->isReporting($event)
            && $this->access->for($user, $event)->has(EventAbility::TaskManage);
    }

    /**
     * The top-level divisions whose report the person writes, from their division roles.
     *
     * @return Collection<int, Division>
     */
    public function divisionsToReport(User $user, Event $event): Collection
    {
        $membership = $this->access->for($user, $event)->membership;

        if ($membership === null || ! $membership->isActive() || ! $this->isReporting($event)) {
            return collect();
        }

        return $membership->activeAssignments()
            ->whereNotNull('division_id')
            ->with('division')
            ->get()
            ->map(fn (EventRoleAssignment $assignment): ?Division => $assignment->division === null ? null : $this->rootOf($assignment->division))
            ->filter()
            ->unique('id')
            ->values();
    }

    public function rootOf(Division $division): Division
    {
        while ($division->parent_id !== null) {
            $division = $division->parent;
        }

        return $division;
    }
}
