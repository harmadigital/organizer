<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\MembershipStatus;
use App\Models\Event;
use App\Models\EventMembership;
use App\Models\EventSession;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * "Hari Ini": what one person needs on opening the app, across the events of the current
 * organization where they serve: their open tasks (late and soonest first, each with Tandai
 * Selesai when they may finish it), the coming week, their latest notices and their events.
 *
 * Someone who oversees every event (events.view) but serves in none sees the running events
 * of the organization instead of an empty page.
 */
class TodayBoard
{
    /**
     * Days of schedule shown, today included.
     */
    public const SCHEDULE_DAYS = 7;

    public function __construct(
        private TaskAuthority $tasks,
        private CalendarFeed $calendar,
        private NotificationInbox $inbox,
        private DisplayTime $time,
        private CurrentOrganization $organization,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $now = CarbonImmutable::now($this->time->timezone())->locale('id');
        $today = $now->startOfDay();
        $memberships = $this->memberships($user);
        $events = $memberships->pluck('event')->keyBy('id');

        if ($events->isEmpty() && $user->can('events.view')) {
            $events = $this->runningEvents();
        }

        return [
            'greeting' => match (true) {
                $now->hour < 11 => 'Selamat pagi',
                $now->hour < 15 => 'Selamat siang',
                $now->hour < 18 => 'Selamat sore',
                default => 'Selamat malam',
            },
            'date_label' => $now->translatedFormat('l, j F Y'),
            'serves' => $memberships->isNotEmpty(),
            'tasks' => $this->openTasks($user, $memberships, $today),
            'schedule' => $this->schedule($user, $today, self::SCHEDULE_DAYS),
            'notices' => $this->inbox->latest($user, 5),
            'events' => $events->map(fn (Event $event): array => $this->eventCard($event, $today))->values()->all(),
        ];
    }

    /**
     * @return Collection<int, EventMembership>
     */
    private function memberships(User $user): Collection
    {
        return EventMembership::query()
            ->where('user_id', $user->getKey())
            ->where('status', MembershipStatus::Active)
            ->whereHas('event', fn (Builder $query) => $query
                ->forOrganization($this->organization->id())
                ->whereIn('status', [EventStatus::Draft, EventStatus::Active]))
            ->with(['event.sessions', 'event.venue:id,name'])
            ->get();
    }

    /**
     * @return Collection<int, Event>
     */
    private function runningEvents(): Collection
    {
        return Event::query()
            ->forOrganization($this->organization->id())
            ->whereIn('status', [EventStatus::Draft, EventStatus::Active])
            ->with(['sessions', 'venue:id,name'])
            ->orderBy('starts_on')
            ->limit(6)
            ->get()
            ->keyBy('id');
    }

    /**
     * Open tasks the person owns or helps with, late ones first, then by deadline; tasks
     * without a deadline last.
     *
     * @param  Collection<int, EventMembership>  $memberships
     * @return list<array<string, mixed>>
     */
    private function openTasks(User $user, Collection $memberships, CarbonImmutable $today): array
    {
        if ($memberships->isEmpty()) {
            return [];
        }

        $membershipIds = $memberships->modelKeys();
        $events = $memberships->pluck('event')->keyBy('id');

        return Task::query()
            ->open()
            ->whereIn('event_id', $events->keys())
            ->where(fn (Builder $query) => $query
                ->whereIn('owner_membership_id', $membershipIds)
                ->orWhereHas('assignees', fn (Builder $assignees) => $assignees->whereIn('event_memberships.id', $membershipIds)))
            ->with(['division:id,name', 'parent:id,title', 'assignees:id'])
            ->get()
            ->each(fn (Task $task) => $task->setRelation('event', $events[$task->event_id]))
            ->sortBy(fn (Task $task): string => ($task->due_on === null ? '9999-12-31' : $task->due_on->toDateString()).' '.str_pad((string) $task->id, 10, '0', STR_PAD_LEFT))
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'parent' => $task->parent?->title,
                'event' => $events->count() > 1 ? $task->event->name : null,
                'division' => $task->division?->name ?? 'Pengurus Inti',
                'url' => route('events.tasks.detail', [$task->event_id, $task]),
                'app_url' => route('app.events.task', [$task->event_id, $task]),
                'complete_url' => route('events.tasks.complete', [$task->event_id, $task]),
                'can_complete' => $this->tasks->canComplete($user, $task),
                'due' => $this->due($task, $today),
            ])
            ->values()
            ->all();
    }

    /**
     * How near a task's deadline is, in words: "Terlambat 3 hari", "Besok", "5 hari lagi".
     *
     * @return array{label: string, tone: string}|null Tone "late", "soon" (within a week) or "".
     */
    public function due(Task $task, CarbonImmutable $today): ?array
    {
        if ($task->due_on === null) {
            return null;
        }

        $days = (int) $today->diffInDays(CarbonImmutable::parse($task->due_on->toDateString(), $this->time->timezone()), false);

        return match (true) {
            $days < 0 => ['label' => 'Terlambat '.abs($days).' hari', 'tone' => 'late'],
            $days === 0 => ['label' => 'Hari ini', 'tone' => 'soon'],
            $days === 1 => ['label' => 'Besok', 'tone' => 'soon'],
            $days <= 7 => ['label' => $days.' hari lagi', 'tone' => 'soon'],
            default => ['label' => $task->due_on->locale('id')->translatedFormat('j M Y'), 'tone' => ''],
        };
    }

    /**
     * Meetings, acara and kegiatan of the coming days from Kalender Saya, grouped by day.
     * Task deadlines are left out: they are in the task list already.
     *
     * @return list<array{date_label: string, is_today: bool, items: list<array<string, mixed>>}>
     */
    public function schedule(User $user, CarbonImmutable $today, int $days): array
    {
        return collect($this->calendar->forPerson($user, $today, $today->addDays($days)))
            ->reject(fn (array $item): bool => $item['type'] === 'task')
            ->groupBy(fn (array $item): string => max(substr($item['start'], 0, 10), $today->toDateString()))
            ->sortKeys()
            ->map(fn (Collection $items, string $day): array => [
                'date_label' => $day === $today->toDateString() ? 'Hari ini' : CarbonImmutable::parse($day)->locale('id')->translatedFormat('l, j F'),
                'is_today' => $day === $today->toDateString(),
                'items' => $items->map(fn (array $item): array => [
                    'day_number' => CarbonImmutable::parse($day)->format('j'),
                    'month_label' => CarbonImmutable::parse($day)->locale('id')->translatedFormat('M'),
                    'weekday_label' => CarbonImmutable::parse($day)->locale('id')->translatedFormat('l'),
                    'is_today' => $day === $today->toDateString(),
                    'title' => $item['title'],
                    'type' => $item['type'],
                    'type_label' => $item['type_label'],
                    'time_label' => $item['all_day'] ? null : $item['time_label'],
                    'tone' => $item['tone'],
                    'url' => $item['url'] ?? route('calendar.index'),
                    'app_url' => str_starts_with($item['id'], 'meeting-')
                        ? route('app.events.meeting', [$item['event_id'], (int) substr($item['id'], 8)])
                        : null,
                    'event_name' => $item['event_name'],
                    'location' => $item['location'],
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function eventCard(Event $event, CarbonImmutable $today): array
    {
        $next = $event->sessions->first(fn (EventSession $session): bool => ! $session->isPast($today));
        $days = $next === null ? null : (int) $today->diffInDays(CarbonImmutable::parse($next->starts_on->toDateString(), $this->time->timezone()), false);

        return [
            'id' => $event->id,
            'name' => $event->name,
            'url' => route('events.overview', $event),
            'date_label' => $event->dateRangeLabel(),
            'status' => ['label' => $event->status->label(), 'tone' => $event->status->tone()],
            'next' => $next === null ? null : [
                'title' => $next->title,
                'date_label' => $next->dateLabel(),
                'countdown' => match (true) {
                    $days > 1 => $days.' hari lagi',
                    $days === 1 => 'Besok',
                    default => 'Hari ini',
                },
            ],
        ];
    }
}
