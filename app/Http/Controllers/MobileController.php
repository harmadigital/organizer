<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Models\Event;
use App\Models\EventRoleAssignment;
use App\Models\Task;
use App\Models\User;
use App\Services\AppWorkspace;
use App\Services\CommitteeNotifier;
use App\Services\DisplayTime;
use App\Services\EventAccess;
use App\Services\EventSummary;
use App\Services\NotificationInbox;
use App\Services\TaskAuthority;
use App\Services\TodayBoard;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * The phone app's own screens across events: Beranda, Tugas, Jadwal, Notifikasi and Akun.
 * They read through the same services as the web; nothing here writes committee data.
 */
class MobileController extends Controller
{
    /**
     * Days ahead shown on Jadwal.
     */
    private const SCHEDULE_DAYS = 30;

    public function __construct(
        private AppWorkspace $workspace,
        private TodayBoard $board,
        private NotificationInbox $inbox,
        private DisplayTime $time,
    ) {}

    public function home(Request $request): View
    {
        $user = $request->user();
        $event = $this->workspace->current($user);
        $board = $this->board->build($user);
        $today = collect($board['schedule'])->firstWhere('is_today', true);

        return view('mobile.home', [
            'shell' => $this->workspace->shell($user, $event),
            'board' => $board,
            'tasks' => array_slice($board['tasks'], 0, 3),
            'lateCount' => collect($board['tasks'])->where('due.tone', 'late')->count(),
            'eventCard' => $event === null ? null : collect($board['events'])->firstWhere('id', $event->id),
            'features' => $event === null ? null : $this->workspace->features($user, $event),
            'todayItems' => $today['items'] ?? [],
            'invitations' => $this->workspace->invitations($user),
        ]);
    }

    /**
     * Two tabs. "Saya": the person's open tasks in three groups (late, this week, later).
     * "Tim": every open task of the event in use that the person may see, to follow the
     * others' work and comment on it.
     */
    public function tasks(Request $request, TaskAuthority $authority): View
    {
        $user = $request->user();
        $event = $this->workspace->current($user);
        $showTeam = $request->query('tab') === 'tim';
        $mine = collect($this->board->build($user)['tasks']);

        return view('mobile.tasks', [
            'shell' => $this->workspace->shell($user, $event),
            'showTeam' => $showTeam,
            'total' => $mine->count(),
            'groups' => $showTeam ? [] : array_filter([
                'Terlambat' => $mine->where('due.tone', 'late')->values()->all(),
                'Minggu ini' => $mine->where('due.tone', 'soon')->values()->all(),
                'Nanti' => $mine->reject(fn (array $task): bool => in_array($task['due']['tone'] ?? '', ['late', 'soon'], true))->values()->all(),
            ]),
            'team' => $showTeam && $event !== null ? $this->teamTasks($user, $event, $authority) : [],
        ]);
    }

    /**
     * Open tasks of the event the person may see, soonest deadline first, with the division
     * filter of the "Tim" tab.
     *
     * @return array{tasks: list<array<string, mixed>>, divisions: list<array{key: string, name: string, count: int}>}
     */
    private function teamTasks(User $user, Event $event, TaskAuthority $authority): array
    {
        $today = CarbonImmutable::now($this->time->timezone())->startOfDay();
        $tasks = $authority->visibleTasks($user, $event)
            ->open()
            ->where('status', '!=', TaskStatus::Draft)
            ->with(['division:id,name,sort_order', 'owner.user:id,name', 'parent:id,title', 'assignees:id'])
            ->withCount('comments')
            ->get()
            ->each(fn (Task $task) => $task->setRelation('event', $event))
            ->sortBy(fn (Task $task): string => ($task->due_on?->toDateString() ?? '9999-12-31').str_pad((string) $task->id, 10, '0', STR_PAD_LEFT))
            ->values();

        return [
            'tasks' => $tasks->map(fn (Task $task): array => [
                'title' => $task->title,
                'parent' => null,
                'owner' => $task->owner?->user?->name ?? 'Belum ada PIC',
                'owner_initial' => $task->owner?->user ? mb_strtoupper(mb_substr($task->owner->user->name, 0, 1)) : null,
                'division' => $task->division?->name ?? EventSummary::CORE_TEAM,
                'division_key' => (string) ($task->division_id ?? 'inti'),
                'app_url' => route('app.events.task', [$event, $task]),
                'complete_url' => route('events.tasks.complete', [$event, $task]),
                'can_complete' => $authority->canComplete($user, $task),
                'due' => $this->board->due($task, $today),
                'comments' => $task->comments_count,
            ])->all(),
            'divisions' => $tasks
                ->groupBy(fn (Task $task): string => (string) ($task->division_id ?? 'inti'))
                ->map(fn (Collection $group, string $key): array => [
                    'key' => $key,
                    'name' => $group->first()->division?->name ?? EventSummary::CORE_TEAM,
                    'count' => $group->count(),
                    'order' => $key === 'inti' ? -1 : (int) $group->first()->division->sort_order,
                ])
                ->sortBy(fn (array $division): string => str_pad((string) ($division['order'] + 1), 6, '0', STR_PAD_LEFT).$division['name'])
                ->map(fn (array $division): array => ['key' => $division['key'], 'name' => $division['name'], 'count' => $division['count']])
                ->values()
                ->all(),
        ];
    }

    public function schedule(Request $request): View
    {
        $user = $request->user();
        $today = CarbonImmutable::now($this->time->timezone())->startOfDay();

        return view('mobile.schedule', [
            'shell' => $this->workspace->shell($user, $this->workspace->current($user)),
            'days' => $this->board->schedule($user, $today, self::SCHEDULE_DAYS),
            'scheduleDays' => self::SCHEDULE_DAYS,
        ]);
    }

    public function notifications(Request $request, CommitteeNotifier $notifier): View
    {
        $user = $request->user();
        $notifier->remindersFor($user);
        $notices = $this->inbox->visibleTo($user)->simplePaginate(30);

        return view('mobile.notifications', [
            'shell' => $this->workspace->shell($user, $this->workspace->current($user)),
            'notices' => $notices,
            'groups' => collect($notices->items())->map(fn (DatabaseNotification $notice): array => $this->inbox->present($notice))->groupBy('day'),
            'unread' => $this->inbox->unreadCount($user),
        ]);
    }

    /**
     * Marks the notice read and opens its screen in the app: the task or meeting, the meeting
     * list for a cancelled meeting, otherwise Beranda (where invitations are answered). The app
     * never sends people to the web pages.
     */
    public function openNotice(Request $request, string $notification): RedirectResponse
    {
        $notice = $this->inbox->visibleTo($request->user())->whereKey($notification)->firstOrFail();
        $notice->markAsRead();
        $path = (string) ($notice->data['path'] ?? '');

        if (preg_match('#/events/(\d+)/(tasks|meetings)/(\d+)(?:$|[\#?])#', $path, $match) === 1) {
            $url = route($match[2] === 'tasks' ? 'app.events.task' : 'app.events.meeting', [(int) $match[1], (int) $match[3]]);

            return redirect()->to($url.(str_ends_with($path, '#komentar') ? '#komentar' : ''));
        }

        if (preg_match('#/events/(\d+)/meetings(?:$|[\#?])#', $path, $match) === 1) {
            return redirect()->route('app.events.meetings', (int) $match[1]);
        }

        return redirect()->route('app.home');
    }

    public function account(Request $request, EventAccess $access): View
    {
        $user = $request->user();
        $event = $this->workspace->current($user);
        $membership = $event === null ? null : $access->for($user, $event)->membership;

        return view('mobile.account', [
            'shell' => $this->workspace->shell($user, $event),
            'user' => $user,
            'roles' => $membership === null ? [] : $membership->activeAssignments()
                ->with(['committeeRole:id,name', 'division:id,name'])
                ->get()
                ->map(fn (EventRoleAssignment $assignment): string => $assignment->committeeRole->name.($assignment->division ? ' · '.$assignment->division->name : ''))
                ->all(),
        ]);
    }

    public function chooseEvent(Request $request, Event $event): RedirectResponse
    {
        abort_unless($this->workspace->choose($request->user(), $event), 404);

        return redirect()->route('app.home');
    }

    /**
     * "Buka versi web": the phone keeps the full web for the rest of the session.
     */
    public function useWeb(Request $request): RedirectResponse
    {
        $request->session()->put(AppWorkspace::PREFERS_WEB_KEY, true);

        return redirect()->route('dashboard.index');
    }
}
