<?php

namespace App\Policies;

use App\Enums\CommitteeRoleKind;
use App\Enums\EventAbility;
use App\Models\Event;
use App\Models\User;
use App\Services\CalendarAuthority;
use App\Services\CloseoutAuthority;
use App\Services\EventAccess;
use App\Services\FinanceAuthority;
use App\Services\LibraryAuthority;
use App\Services\MeetingAuthority;
use App\Services\TaskAuthority;

class EventPolicy
{
    public function __construct(
        private EventAccess $access,
        private TaskAuthority $work,
        private MeetingAuthority $meetings,
        private LibraryAuthority $library,
        private CalendarAuthority $calendar,
        private FinanceAuthority $finance,
        private CloseoutAuthority $closeout,
    ) {}

    public function create(User $user): bool
    {
        return $user->can('events.create');
    }

    /**
     * Anyone who holds an active role in the event, or may oversee every event.
     */
    public function view(User $user, Event $event): bool
    {
        return $this->access->for($user, $event)->hasAnywhere(EventAbility::EventView);
    }

    public function update(User $user, Event $event): bool
    {
        return $event->isEditable() && $this->access->for($user, $event)->has(EventAbility::EventUpdate);
    }

    /**
     * Moving between phases is part of running the event, so it follows the right to edit it.
     */
    public function changePhase(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    /**
     * Activating, completing, cancelling, reopening and archiving are organization decisions.
     */
    public function changeStatus(User $user, Event $event): bool
    {
        return $user->can('events.change-status');
    }

    public function viewCommittee(User $user, Event $event): bool
    {
        return $this->access->for($user, $event)->hasAnywhere(EventAbility::CommitteeView);
    }

    /**
     * Creating, renaming and removing divisions.
     */
    public function manageDivisions(User $user, Event $event): bool
    {
        return $event->isEditable() && $this->access->for($user, $event)->has(EventAbility::CommitteeManage);
    }

    /**
     * The "Program & Tugas" tab: work programs and tasks the person may see.
     */
    public function viewWork(User $user, Event $event): bool
    {
        return $this->work->canViewWork($user, $event);
    }

    /**
     * The "Rapat & Notulen" tab.
     */
    public function viewMeetings(User $user, Event $event): bool
    {
        return $this->meetings->canView($user, $event);
    }

    /**
     * The "Media & Dokumen" tab.
     */
    public function viewLibrary(User $user, Event $event): bool
    {
        return $this->library->canView($user, $event);
    }

    /**
     * The "Kalender" tab.
     */
    public function viewCalendar(User $user, Event $event): bool
    {
        return $this->calendar->canView($user, $event);
    }

    /**
     * The "Keuangan" tab: every active member reads the budget and the money in and out.
     */
    public function viewFinance(User $user, Event $event): bool
    {
        return $this->finance->canView($user, $event);
    }

    /**
     * The "Penutupan" tab: laporan seksi, evaluation and the LPJ, from the evaluation phase on.
     */
    public function viewCloseout(User $user, Event $event): bool
    {
        return $this->closeout->canView($user, $event);
    }

    /**
     * "Laporan Kondisi" is written for the core team and the supervisors: the Ketua, Wakil
     * Ketua, Sekretaris, Bendahara and Komite / Pengawas of the event, and whoever oversees
     * every event of the organization (events.view).
     */
    public function viewSummary(User $user, Event $event): bool
    {
        if ($user->can('events.view')) {
            return true;
        }

        $permissions = $this->access->for($user, $event);

        return $permissions->isActiveMember() && collect([
            CommitteeRoleKind::Chair,
            CommitteeRoleKind::Deputy,
            CommitteeRoleKind::Secretary,
            CommitteeRoleKind::Treasurer,
            CommitteeRoleKind::Supervisor,
        ])->contains(fn (CommitteeRoleKind $kind): bool => $permissions->holdsKind($kind));
    }
}
