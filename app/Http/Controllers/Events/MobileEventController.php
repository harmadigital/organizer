<?php

namespace App\Http\Controllers\Events;

use App\Enums\FinanceKind;
use App\Enums\MembershipStatus;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\BudgetItem;
use App\Models\Division;
use App\Models\Document;
use App\Models\Event;
use App\Models\EventMembership;
use App\Models\EventRoleAssignment;
use App\Models\FinanceTransaction;
use App\Models\Meeting;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Services\AppWorkspace;
use App\Services\CloseoutAuthority;
use App\Services\CloseoutReport;
use App\Services\DisplayTime;
use App\Services\EventSummary;
use App\Services\FinanceReport;
use App\Services\NotificationInbox;
use App\Services\RichText;
use App\Services\TaskAuthority;
use App\Services\TodayBoard;
use App\Services\WorkProgress;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The phone app's screens inside one event: the role corners (Kas, Rapat, Seksi Saya,
 * Laporan) and a task. They only read; forms post to the same event routes as the web.
 */
class MobileEventController extends Controller
{
    /**
     * Buku kas entries per page on Kas.
     */
    private const ENTRIES_PER_PAGE = 20;

    public function __construct(
        private AppWorkspace $workspace,
        private DisplayTime $time,
    ) {}

    /**
     * Kas: the balance, what each division has left and the buku kas, newest first, 20 at a
     * time. ?seksi= (a division id, or "inti" for Pengurus Inti) narrows it to one division:
     * its budget per pos and rincian and only its expenses. The Bendahara also gets the forms
     * for money in and out (AppWorkspace::keepsCash).
     */
    public function cash(Request $request, Event $event, FinanceReport $finance): View
    {
        Gate::authorize('viewFinance', $event);

        $user = $request->user();
        $report = $finance->build($event);
        $budgetItems = $event->budgetItems()->orderBy('sort_order')->orderBy('id')->get(['id', 'parent_id', 'division_id', 'title']);
        $canManage = $this->workspace->keepsCash($user, $event);
        $divisions = collect($report['divisions'])->map(fn (array $division): array => [
            ...$division,
            'key' => $division['id'] === null ? 'inti' : (string) $division['id'],
        ]);
        $filterKey = (string) $request->query('seksi', '');
        $selected = $filterKey === '' ? null : $divisions->firstWhere('key', $filterKey);
        $entries = $event->transactions()
            ->with(['division:id,name', 'budgetItem:id,title'])
            ->withCount('documents')
            ->when($selected !== null, fn ($query) => $query
                ->where('kind', FinanceKind::Expense)
                ->when($selected['id'] === null, fn ($expenses) => $expenses->whereNull('division_id'), fn ($expenses) => $expenses->where('division_id', $selected['id'])))
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->simplePaginate(self::ENTRIES_PER_PAGE, ['*'], 'halaman')
            ->withQueryString();

        return view('mobile.cash', [
            'shell' => $this->shell($request, $event),
            'event' => $event,
            'totals' => $report['totals'],
            'divisions' => $divisions->filter(fn (array $division): bool => $division['planned'] > 0 || $division['spent'] > 0)->values()->all(),
            'selected' => $selected === null ? null : [
                ...$selected,
                'lines' => collect($selected['positions'])->map(fn (array $pos): array => [
                    'title' => $pos['item']->title,
                    'planned' => $pos['planned'],
                    'spent' => $pos['spent'],
                    'percent' => $pos['percent'],
                    'is_over' => $pos['status']['key'] === 'over',
                    'unallocated' => $pos['unallocated'],
                    'over_allocated' => $pos['over_allocated'],
                    'rincian' => collect($pos['rincian'])->map(fn (array $line): array => [
                        'title' => $line['item']->title,
                        'planned' => $line['planned'],
                        'spent' => $line['spent'],
                        'is_over' => $line['status']['key'] === 'over',
                    ])->all(),
                ])->all(),
            ],
            'filterKey' => $selected === null ? '' : $filterKey,
            'entries' => $entries,
            'entryRows' => collect($entries->items())->map(fn (FinanceTransaction $entry): array => [
                'is_income' => $entry->kind === FinanceKind::Income,
                'description' => $entry->description,
                'amount' => FinanceReport::rupiah($entry->amount),
                'date_label' => $entry->occurred_on->locale('id')->translatedFormat('j M Y'),
                'where' => $entry->kind === FinanceKind::Income
                    ? ($entry->party ?? 'Dana masuk')
                    : collect([$selected === null ? ($entry->division?->name ?? FinanceReport::CORE_TEAM) : null, $entry->budgetItem?->title ?? 'Di luar anggaran'])->filter()->join(' · '),
                'receipts' => $entry->documents_count,
            ])->all(),
            'form' => ! $canManage ? null : [
                'url' => route('events.finance.transactions.insert', $event),
                'today' => now($this->time->timezone())->toDateString(),
                'divisions' => ['' => FinanceReport::CORE_TEAM] + $event->divisions()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all(),
                'division_default' => $selected === null ? '' : (string) ($selected['id'] ?? ''),
                'budget_items' => $budgetItems->map(fn (BudgetItem $item): array => [
                    'id' => $item->id,
                    'division_id' => $item->division_id,
                    'label' => $item->parent_id === null ? $item->title : ($budgetItems->firstWhere('id', $item->parent_id)?->title.' › '.$item->title),
                ])->all(),
                'open' => in_array($request->query('catat'), ['masuk', 'keluar'], true) ? $request->query('catat') : null,
            ],
        ]);
    }

    /**
     * Rapat, for reading: today's and coming meetings first, then earlier ones and whether
     * their minutes are written. Everything about a meeting is entered on the desktop web.
     */
    public function meetings(Request $request, Event $event): View
    {
        Gate::authorize('viewMeetings', $event);

        $today = now($this->time->timezone())->toDateString();
        $present = fn (Meeting $meeting): array => [
            'title' => $meeting->title,
            'url' => route('app.events.meeting', [$event, $meeting]),
            'date_label' => $meeting->meets_on->locale('id')->translatedFormat('l, j F Y'),
            'time_label' => $meeting->timeLabel(),
            'location' => $meeting->location,
            'division' => $meeting->division?->name ?? EventSummary::CORE_TEAM,
            'has_minutes' => $meeting->hasMinutes(),
            'present' => $meeting->attendees_count,
            'is_today' => $meeting->meets_on->toDateString() === $today,
        ];
        $query = fn () => $event->meetings()->with('division:id,name')->withCount('attendees');

        return view('mobile.meetings', [
            'shell' => $this->shell($request, $event),
            'event' => $event,
            'upcoming' => $query()->where('meets_on', '>=', $today)->orderBy('meets_on')->orderBy('starts_at')->limit(20)->get()->map($present)->all(),
            'past' => $query()->where('meets_on', '<', $today)->orderByDesc('meets_on')->orderByDesc('starts_at')->limit(20)->get()->map($present)->all(),
        ]);
    }

    /**
     * One meeting, for reading: who came, the minutes, the decisions and the follow-ups.
     */
    public function meeting(Request $request, Event $event, Meeting $meeting, NotificationInbox $inbox, RichText $richText): View
    {
        Gate::authorize('viewMeetings', $event);

        $inbox->markSubjectRead($request->user(), 'meeting:'.$meeting->getKey());
        $meeting->setRelation('event', $event)->load([
            'division:id,name',
            'minutesAuthor:id,name',
            'attendees.user:id,name',
            'decisions',
            'actionItems.owner.user:id,name',
            'actionItems.task:id,title,status',
        ]);

        return view('mobile.meeting', [
            'shell' => $this->shell($request, $event),
            'event' => $event,
            'meeting' => $meeting,
            'present' => $meeting->attendees->map(fn (EventMembership $membership): string => $membership->user->name)->sort()->values()->all(),
            'minutesHtml' => $richText->sanitize($meeting->minutes),
        ]);
    }

    /**
     * Seksi Saya: how far the division is, its open tasks, who serves in it and its latest
     * photos and documents. A division counts its sub-divisions.
     */
    public function division(Request $request, Event $event, Division $division, TaskAuthority $authority, WorkProgress $progress, TodayBoard $board, CloseoutAuthority $closeout): View
    {
        Gate::authorize('viewWork', $event);

        $user = $request->user();
        $today = CarbonImmutable::now($this->time->timezone())->startOfDay();
        $divisionIds = [$division->id, ...$event->divisions()->where('parent_id', $division->id)->pluck('id')->all()];
        $tasks = $authority->visibleTasks($user, $event)
            ->whereIn('division_id', $divisionIds)
            ->with(['owner.user:id,name', 'parent:id,title', 'assignees:id'])
            ->get()
            ->each(fn (Task $task) => $task->setRelation('event', $event));
        $row = fn (Task $task): array => [
            'title' => $task->title,
            'parent' => $task->parent?->title,
            'owner' => $task->owner?->user?->name,
            'owner_initial' => $task->owner?->user ? mb_strtoupper(mb_substr($task->owner->user->name, 0, 1)) : null,
            'app_url' => route('app.events.task', [$event, $task]),
            'complete_url' => route('events.tasks.complete', [$event, $task]),
            'can_complete' => $authority->canComplete($user, $task),
            'due' => $board->due($task, $today),
        ];

        return view('mobile.division', [
            'shell' => $this->shell($request, $event),
            'event' => $event,
            'division' => $division,
            'progress' => $progress->of($tasks),
            'counts' => [
                'open' => $tasks->filter(fn (Task $task): bool => ! $task->status->isClosed() && $task->status !== TaskStatus::Draft)->count(),
                'late' => $tasks->filter(fn (Task $task): bool => $task->isOverdue($today))->count(),
                'done' => $tasks->where('status', TaskStatus::Completed)->count(),
            ],
            'openTasks' => $tasks->filter(fn (Task $task): bool => ! $task->status->isClosed() && $task->status !== TaskStatus::Draft)
                ->sortBy(fn (Task $task): string => ($task->due_on?->toDateString() ?? '9999-12-31').str_pad((string) $task->id, 10, '0', STR_PAD_LEFT))
                ->map($row)->values()->all(),
            'report' => $this->divisionReport($user, $event, $division->setRelation('event', $event), $closeout),
            'members' => EventRoleAssignment::query()
                ->whereIn('division_id', $divisionIds)
                ->whereNull('ends_at')
                ->whereHas('membership', fn ($query) => $query->where('status', MembershipStatus::Active))
                ->with(['membership.user:id,name', 'committeeRole:id,name,sort_order'])
                ->get()
                ->sortBy(fn (EventRoleAssignment $assignment): string => str_pad((string) $assignment->committeeRole->sort_order, 6, '0', STR_PAD_LEFT).$assignment->membership->user->name)
                ->map(fn (EventRoleAssignment $assignment): array => ['name' => $assignment->membership->user->name, 'role' => $assignment->committeeRole->name])
                ->values()->all(),
            'documents' => Document::query()
                ->where('event_id', $event->getKey())
                ->where('category', Document::LIBRARY)
                ->whereIn('division_id', $divisionIds)
                ->latest('id')
                ->limit(6)
                ->get()
                ->map(fn (Document $document): array => [
                    'title' => $document->title,
                    'url' => $document->isLink() ? $document->url : route('events.library.download', [$event, $document]),
                    'is_link' => $document->isLink(),
                    'when' => $this->time->toLocal($document->created_at)->diffForHumans(),
                ])->all(),
        ]);
    }

    /**
     * Laporan: Laporan Kondisi for reading on a phone.
     */
    public function report(Request $request, Event $event, EventSummary $summary): View
    {
        Gate::authorize('viewSummary', $event);

        return view('mobile.report', [
            'shell' => $this->shell($request, $event),
            'event' => $event,
            'summary' => $summary->build($request->user(), $event),
        ]);
    }

    /**
     * Laporan Kegiatan: the laporan umum and a laporan per acara, written by the core team in
     * the evaluation phase; everyone who sees Penutupan may read it.
     */
    public function closeout(Request $request, Event $event, CloseoutReport $report): View
    {
        Gate::authorize('viewCloseout', $event);
        $closeout = $report->build($request->user(), $event);

        return view('mobile.closeout', [
            'shell' => $this->shell($request, $event),
            'event' => $event,
            'canWrite' => $closeout['can_write_global'],
            'global' => $closeout['event_report'],
            'acara' => $closeout['acara'],
        ]);
    }

    public function task(Request $request, Event $event, Task $task, TaskAuthority $authority, NotificationInbox $inbox, TodayBoard $board): View
    {
        $user = $request->user();
        abort_unless($authority->canView($user, $task), 403);

        $inbox->markSubjectRead($user, 'task:'.$task->getKey());
        $task->load([
            'division:id,name',
            'parent:id,title',
            'owner.user:id,name',
            'assignees.user:id,name',
            'children' => fn ($children) => $children->orderBy('id'),
        ]);
        $today = CarbonImmutable::now($this->time->timezone())->startOfDay();

        return view('mobile.task', [
            'shell' => $this->shell($request, $event),
            'event' => $event,
            'task' => $task,
            'due' => $task->status->isClosed() ? null : $board->due($task, $today),
            'canComplete' => $authority->canComplete($user, $task),
            'subtasks' => $task->children->reject(fn (Task $child): bool => $child->status === TaskStatus::Cancelled)->map(fn (Task $child): array => [
                'title' => $child->title,
                'url' => route('app.events.task', [$event, $child]),
                'is_done' => $child->status === TaskStatus::Completed,
            ])->values()->all(),
            'comments' => $task->comments()->with('author:id,name')->orderBy('id')->get()
                ->map(fn (TaskComment $comment): array => $this->presentComment($comment, $user, $event, $task, $authority))
                ->all(),
            'commentForm' => $authority->canComment($user, $task) ? [
                'url' => route('events.tasks.comments.insert', [$event, $task]),
            ] : null,
            'commentsFeed' => route('app.events.task.comments', [$event, $task]),
        ]);
    }

    /**
     * Comments newer than ?after, so an open task shows new comments without reloading.
     * Posting and removing go through the web's task comment routes.
     */
    public function taskComments(Request $request, Event $event, Task $task, TaskAuthority $authority): JsonResponse
    {
        $user = $request->user();
        abort_unless($authority->canView($user, $task), 403);

        $comments = $task->comments()
            ->with('author:id,name')
            ->where('id', '>', $request->integer('after'))
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn (TaskComment $comment): array => $this->presentComment($comment, $user, $event, $task, $authority));

        return $this->jsonSuccess([
            'comments' => $comments->all(),
            'ids' => $task->comments()->pluck('id')->all(),
        ]);
    }

    /**
     * @return array{id: int, author: string, initial: string, when: string, body: string, is_mine: bool, delete_url: ?string}
     */
    private function presentComment(TaskComment $comment, User $viewer, Event $event, Task $task, TaskAuthority $authority): array
    {
        $author = $comment->author?->name ?? 'Pengguna dihapus';

        return [
            'id' => $comment->id,
            'author' => $author,
            'initial' => mb_strtoupper(mb_substr($author, 0, 1)),
            'when' => $this->time->toLocal($comment->created_at)->locale('id')->diffForHumans(),
            'body' => $comment->body,
            'is_mine' => $comment->user_id === $viewer->getKey(),
            'delete_url' => $authority->canDeleteComment($viewer, $comment->setRelation('task', $task->setRelation('event', $event)))
                ? route('events.tasks.comments.delete', [$event, $task, $comment])
                : null,
        ];
    }

    /**
     * The laporan seksi shown on Seksi Saya in the evaluation phase: the report of the
     * top-level division (a sub-division writes in its parent's).
     *
     * @return array<string, mixed>|null
     */
    private function divisionReport(User $user, Event $event, Division $division, CloseoutAuthority $closeout): ?array
    {
        if (! $closeout->isReporting($event)) {
            return null;
        }

        $root = $closeout->rootOf($division);
        $report = $event->divisionReports()->where('division_id', $root->id)->with('photos')->first();

        return [
            'division' => $root->name,
            'can_write' => $closeout->canWrite($user, $root->setRelation('event', $event)),
            'save_url' => route('events.reports.save', [$event, $root]),
            'summary' => $report?->summary,
            'obstacles' => $report?->obstacles,
            'recommendations' => $report?->recommendations,
            'photos' => $report === null ? [] : $report->photos->map(fn (Document $photo): array => [
                'url' => route('events.reports.photo', [$event, $root, $photo->id]),
                'delete_url' => route('events.reports.photo.delete', [$event, $root, $photo->id]),
                'title' => $photo->title,
            ])->all(),
        ];
    }

    /**
     * The app follows the event being looked at, when the person serves in it.
     *
     * @return array<string, mixed>
     */
    private function shell(Request $request, Event $event): array
    {
        $user = $request->user();
        $this->workspace->choose($user, $event);

        return $this->workspace->shell($user, $this->workspace->current($user) ?? $event);
    }
}
