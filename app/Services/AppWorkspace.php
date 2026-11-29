<?php

namespace App\Services;

use App\Enums\CommitteeRoleKind;
use App\Enums\EventStatus;
use App\Enums\MembershipStatus;
use App\Models\Division;
use App\Models\Event;
use App\Models\EventMembership;
use App\Models\EventRoleAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The phone app ("Organizer" PWA): which event a person is working on and what their roles
 * let them do there.
 *
 * The app shows one event at a time, chosen from the running events where the person serves
 * and remembered in the session. Beyond the tasks everyone has, each role gets its own
 * corner: Kas for the Bendahara, Seksi Saya for each division the person serves in
 * and Laporan for the core team and the supervisors. Rapat is for reading only, for everyone:
 * attendance, minutes, decisions and follow-ups are entered on the desktop web. Every check is
 * the same one the web uses.
 */
class AppWorkspace
{
    public const SESSION_KEY = 'organizer.app_event';

    /**
     * Set when someone on a phone chose the full web from the app; lasts the session.
     */
    public const PREFERS_WEB_KEY = 'organizer.prefers_web';

    /**
     * Phones open the app instead of the web home page, unless the person asked for the web.
     * Tablets and computers keep the web.
     */
    public function shouldOpenApp(Request $request): bool
    {
        return ! $request->session()->get(self::PREFERS_WEB_KEY, false) && self::isPhone($request);
    }

    /**
     * A phone, not a tablet or a computer: it gets the app's own screens, login included.
     */
    public static function isPhone(Request $request): bool
    {
        return preg_match('/Android.+Mobile|iPhone|iPod|Windows Phone|Opera Mini|IEMobile/i', (string) $request->userAgent()) === 1;
    }

    public function __construct(
        private EventAccess $access,
        private FinanceAuthority $finance,
        private MeetingAuthority $meetings,
        private LibraryAuthority $library,
        private TaskAuthority $tasks,
        private CurrentOrganization $organization,
        private CloseoutAuthority $closeout,
    ) {}

    /**
     * Running events (Draft or Active) of the current organization where the person serves,
     * soonest first.
     *
     * @return Collection<int, Event>
     */
    public function events(User $user): Collection
    {
        return Event::query()
            ->forOrganization($this->organization->id())
            ->whereIn('status', [EventStatus::Draft, EventStatus::Active])
            ->whereHas('memberships', fn (Builder $query) => $query
                ->where('user_id', $user->getKey())
                ->where('status', MembershipStatus::Active))
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * Committee invitations still waiting for an answer, so a new member can accept on the phone.
     *
     * @return list<array{event: string, date_label: string, roles: string, accept_url: string, decline_url: string}>
     */
    public function invitations(User $user): array
    {
        return EventMembership::query()
            ->where('user_id', $user->getKey())
            ->where('status', MembershipStatus::Invited)
            ->whereHas('event', fn (Builder $query) => $query
                ->forOrganization($this->organization->id())
                ->whereIn('status', [EventStatus::Draft, EventStatus::Active]))
            ->with(['event', 'activeAssignments.committeeRole:id,name', 'activeAssignments.division:id,name'])
            ->get()
            ->map(fn (EventMembership $membership): array => [
                'event' => $membership->event->name,
                'date_label' => $membership->event->dateRangeLabel(),
                'roles' => $membership->activeAssignments
                    ->map(fn (EventRoleAssignment $assignment): string => $assignment->committeeRole->name.($assignment->division ? ' '.$assignment->division->name : ''))
                    ->join(', '),
                'accept_url' => route('events.invitation.respond', [$membership->event, 'accept']),
                'decline_url' => route('events.invitation.respond', [$membership->event, 'decline']),
            ])
            ->all();
    }

    /**
     * The event the app shows: the one chosen earlier when the person still serves in it,
     * otherwise the soonest.
     */
    public function current(User $user): ?Event
    {
        $events = $this->events($user);

        return $events->firstWhere('id', session(self::SESSION_KEY)) ?? $events->first();
    }

    public function choose(User $user, Event $event): bool
    {
        if (! $this->events($user)->contains('id', $event->getKey())) {
            return false;
        }

        session([self::SESSION_KEY => $event->getKey()]);

        return true;
    }

    /**
     * What every app screen needs around its content: the event in use, the other events
     * to switch to, and the + button with its two sheets (new task, photo).
     *
     * @return array<string, mixed>
     */
    public function shell(User $user, ?Event $event): array
    {
        if ($event === null) {
            return ['event' => null, 'events' => [], 'actions' => [], 'task_form' => null, 'photo_form' => null];
        }

        $taskDivisions = $this->taskDivisions($user, $event);
        $divisions = $event->divisions()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);

        return [
            'event' => $event,
            'events' => $this->events($user)->map(fn (Event $other): array => [
                'id' => $other->id,
                'name' => $other->name,
                'date_label' => $other->dateRangeLabel(),
                'choose_url' => route('app.choose_event', $other),
                'is_current' => $other->is($event),
            ])->all(),
            'actions' => $this->quickActions($user, $event),
            'task_form' => $taskDivisions === [] ? null : [
                'url' => route('events.tasks.insert', $event),
                'divisions' => $taskDivisions,
                'own_membership_id' => $this->tasks->ownMembershipId($user, $event),
                'members' => $this->tasks->canCreateTasks($user, $event) ? $this->members($event) : [],
            ],
            'photo_form' => ! $this->library->canAdd($user, $event) ? null : [
                'url' => route('events.library.insert', $event),
                'divisions' => ['' => EventSummary::CORE_TEAM] + $divisions->mapWithKeys(fn (Division $division): array => [(string) $division->id => $division->name])->all(),
                'division_id' => $this->photoDivisionId($user, $event),
            ],
        ];
    }

    /**
     * Active committee members by name, for choosing who does a task.
     *
     * @return array<int, string>
     */
    public function members(Event $event): array
    {
        return $event->memberships()
            ->where('event_memberships.status', MembershipStatus::Active)
            ->with('user:id,name')
            ->get()
            ->sortBy(fn (EventMembership $membership): string => $membership->user->name)
            ->mapWithKeys(fn (EventMembership $membership): array => [$membership->id => $membership->user->name])
            ->all();
    }

    /**
     * The role corners shown on Beranda for one event.
     *
     * @return array{
     *     cash: ?array{url: string, can_manage: bool},
     *     meetings: ?array{url: string},
     *     divisions: list<array{id: int, name: string, url: string}>,
     *     report: ?array{url: string},
     *     closeout: list<array{name: string, url: string, written: bool}>,
     *     activity: ?array{url: string, written: int, total: int, has_global: bool}
     * }
     */
    public function features(User $user, Event $event): array
    {
        return [
            'cash' => $this->keepsCash($user, $event)
                ? ['url' => route('app.events.cash', $event), 'can_manage' => true]
                : null,
            'meetings' => $this->meetings->canView($user, $event)
                ? ['url' => route('app.events.meetings', $event)]
                : null,
            'divisions' => $this->divisions($user, $event)
                ->map(fn (Division $division): array => [
                    'id' => $division->id,
                    'name' => $division->name,
                    'url' => route('app.events.division', [$event, $division]),
                ])
                ->values()
                ->all(),
            'report' => Gate::forUser($user)->allows('viewSummary', $event)
                ? ['url' => route('app.events.report', $event)]
                : null,
            // Laporan seksi, only in the evaluation phase.
            'closeout' => $this->closeout->divisionsToReport($user, $event)
                ->map(fn (Division $division): array => [
                    'name' => $division->name,
                    'url' => route('app.events.division', [$event, $division]).'#laporan',
                    'written' => $event->divisionReports()->where('division_id', $division->id)->exists(),
                ])
                ->values()
                ->all(),
            // Laporan umum and laporan acara: the core team, only in the evaluation phase.
            'activity' => $this->closeout->canWriteGlobal($user, $event)
                ? [
                    'url' => route('app.events.closeout', $event),
                    'written' => $event->sessionReports()->count(),
                    'total' => $event->sessions()->count(),
                    'has_global' => $event->report()->exists(),
                ]
                : null,
        ];
    }

    /**
     * What the + button offers in one event, each with the page or sheet it opens.
     *
     * @return list<array{key: string, label: string, hint: string, icon: string, url: ?string, sheet: ?string}>
     */
    public function quickActions(User $user, Event $event): array
    {
        $actions = [];

        if ($this->keepsCash($user, $event)) {
            $actions[] = $this->action('expense', 'Catat pengeluaran', 'Uang keluar, sekalian foto nota', 'out', route('app.events.cash', [$event, 'catat' => 'keluar']));
            $actions[] = $this->action('income', 'Catat dana masuk', 'Persembahan, donasi, sponsor', 'in', route('app.events.cash', [$event, 'catat' => 'masuk']));
        }

        if ($this->library->canAdd($user, $event)) {
            $actions[] = $this->action('photo', 'Foto dokumentasi', 'Simpan foto kegiatan ke Media & Dokumen', 'camera', null, 'photo');
        }

        if ($this->taskDivisions($user, $event) !== []) {
            $actions[] = $this->action('task', 'Tugas baru', 'Catat pekerjaan yang harus dikerjakan', 'task', null, 'task');
        }

        foreach ($this->closeout->divisionsToReport($user, $event) as $division) {
            $actions[] = $this->action('report', 'Laporan '.$division->name, 'Hasil, kendala, dan saran seksi', 'note', route('app.events.division', [$event, $division]).'#laporan');
        }

        if ($this->closeout->canWriteGlobal($user, $event)) {
            $actions[] = $this->action('activity', 'Laporan kegiatan', 'Laporan umum dan laporan tiap acara', 'note', route('app.events.closeout', $event));
        }

        $actions[] = $this->action('complete', 'Selesaikan tugas', 'Tandai tugas Anda yang sudah beres', 'check', route('app.tasks'));

        return $actions;
    }

    /**
     * In the phone app the Kas corner and its forms belong to the Bendahara alone. The rest of
     * the core team may still keep the money on the web (FinanceAuthority).
     */
    public function keepsCash(User $user, Event $event): bool
    {
        return $this->finance->canManage($user, $event)
            && $this->access->for($user, $event)->holdsKind(CommitteeRoleKind::Treasurer);
    }

    /**
     * Where a new task may go: divisions where the person manages tasks, plus the core team
     * when they manage its tasks or may add tasks for themselves. Keys are division ids,
     * "" for the core team.
     *
     * @return array<string, string>
     */
    public function taskDivisions(User $user, Event $event): array
    {
        $options = [];

        if ($this->tasks->canManageTasksIn($user, $event, null) || $this->tasks->canCreateOwnTasks($user, $event)) {
            $options[''] = EventSummary::CORE_TEAM;
        }

        foreach ($event->divisions()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']) as $division) {
            if ($this->tasks->canManageTasksIn($user, $event, $division->id)) {
                $options[(string) $division->id] = $division->name;
            }
        }

        return $options;
    }

    /**
     * The division a photo is filed under by default: the person's own.
     */
    public function photoDivisionId(User $user, Event $event): ?int
    {
        return $this->library->defaultDivisionId($user, $event);
    }

    /**
     * Divisions where the person holds a role, in committee order.
     *
     * @return Collection<int, Division>
     */
    public function divisions(User $user, Event $event): Collection
    {
        $membership = $this->access->for($user, $event)->membership;

        if ($membership === null || ! $membership->isActive()) {
            return collect();
        }

        return $membership->activeAssignments()
            ->whereNotNull('division_id')
            ->with('division:id,event_id,name,sort_order')
            ->get()
            ->map(fn (EventRoleAssignment $assignment): ?Division => $assignment->division)
            ->filter()
            ->unique('id')
            ->sortBy(fn (Division $division): string => str_pad((string) $division->sort_order, 6, '0', STR_PAD_LEFT).$division->name)
            ->values();
    }

    /**
     * @return array{key: string, label: string, hint: string, icon: string, url: ?string, sheet: ?string}
     */
    private function action(string $key, string $label, string $hint, string $icon, ?string $url, ?string $sheet = null): array
    {
        return ['key' => $key, 'label' => $label, 'hint' => $hint, 'icon' => $icon, 'url' => $url, 'sheet' => $sheet];
    }
}
