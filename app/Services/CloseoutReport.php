<?php

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Enums\TaskStatus;
use App\Models\Division;
use App\Models\DivisionReport;
use App\Models\Document;
use App\Models\Event;
use App\Models\EventRoleAssignment;
use App\Models\EventSession;
use App\Models\SessionReport;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Everything the Penutupan tab and the LPJ show about a finished event: the laporan seksi of
 * every top-level division, the evaluation (work, meetings, money, all from Laporan Kondisi so
 * the numbers match) and the checklist before the event is marked completed.
 */
class CloseoutReport
{
    public function __construct(
        private EventSummary $summary,
        private CloseoutAuthority $authority,
        private DisplayTime $time,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $viewer, Event $event): array
    {
        $event->loadMissing(['venue:id,name', 'organization', 'sessions']);
        $summary = $this->summary->build($viewer, $event);
        $roots = $event->divisions()->whereNull('parent_id')->orderBy('sort_order')->orderBy('name')->get();
        $reports = $event->divisionReports()->with(['photos.latestVersion', 'editor:id,name'])->get()->keyBy('division_id');

        $divisionReports = $roots->map(fn (Division $division): array => $this->reportRow($viewer, $event, $division->setRelation('event', $event), $reports->get($division->id)))->values()->all();
        $written = collect($divisionReports)->filter(fn (array $row): bool => $row['report'] !== null)->count();
        $canWriteGlobal = $this->authority->canWriteGlobal($viewer, $event);
        $sessionReports = $event->sessionReports()->with(['photos.latestVersion', 'editor:id,name'])->get()->keyBy('event_session_id');
        $acara = $event->sessions->map(fn (EventSession $session): array => $this->sessionRow($event, $session, $sessionReports->get($session->id), $canWriteGlobal))->values()->all();
        $eventReport = $event->report()->with('editor:id,name')->first();
        $openTasks = $event->tasks()->open()->where('status', '!=', TaskStatus::Draft)->count();

        return [
            'event' => [
                'name' => $event->name,
                'code' => $event->code,
                'organization' => $event->organization?->name,
                'description' => $event->description,
                'date_label' => $event->dateRangeLabel(),
                'venue' => $event->venue?->name ?? $event->location_text,
                'status' => $event->status,
                'phase' => $event->phase,
                'objectives' => $event->objectives()->get()->map(fn ($objective): array => ['type' => $objective->type->label(), 'description' => $objective->description, 'target' => $objective->target])->all(),
                'sessions' => $event->sessions->map(fn (EventSession $session): array => [
                    'title' => $session->title,
                    'date_label' => $session->dateLabel(),
                    'time_label' => $session->timeLabel(),
                    'location' => $session->location ?? $event->venue?->name ?? $event->location_text,
                ])->all(),
            ],
            // Reports can still be written: evaluation phase and the event not closed yet.
            'is_reporting' => $this->authority->isReporting($event) && $event->isEditable(),
            'can_write_global' => $canWriteGlobal,
            'event_report' => [
                'save_url' => route('events.reports.event.save', $event),
                'report' => $eventReport === null ? null : [
                    'summary' => $eventReport->summary,
                    'achievements' => $eventReport->achievements,
                    'obstacles' => $eventReport->obstacles,
                    'recommendations' => $eventReport->recommendations,
                    'author' => $eventReport->editor?->name,
                    'updated_label' => $this->time->format($eventReport->updated_at, 'j F Y H.i'),
                ],
            ],
            'acara' => $acara,
            'reports' => $divisionReports,
            'committee' => $this->committee($event),
            'work' => $summary['work'],
            'divisions' => $summary['divisions'],
            'meetings' => $summary['meetings'],
            'finance' => $summary['finance'],
            'recommendations' => collect(filled($eventReport?->recommendations) ? [['division' => 'Umum', 'text' => $eventReport->recommendations]] : [])
                ->concat(collect($divisionReports)
                    ->filter(fn (array $row): bool => filled($row['report']['recommendations'] ?? null))
                    ->map(fn (array $row): array => ['division' => $row['name'], 'text' => $row['report']['recommendations']]))
                ->values()
                ->all(),
            'checklist' => [
                ['label' => 'Laporan umum', 'value' => $eventReport === null ? 'Belum' : 'Sudah', 'ok' => $eventReport !== null],
                ['label' => 'Laporan acara masuk', 'value' => collect($acara)->whereNotNull('report')->count().' dari '.count($acara), 'ok' => $acara !== [] && collect($acara)->every(fn (array $row): bool => $row['report'] !== null)],
                ['label' => 'Laporan seksi masuk', 'value' => $written.' dari '.count($divisionReports), 'ok' => $divisionReports !== [] && $written === count($divisionReports)],
                ['label' => 'Tugas yang belum selesai', 'value' => (string) $openTasks, 'ok' => $openTasks === 0],
                ['label' => 'Rapat tanpa notulen', 'value' => (string) count($summary['meetings']['without_minutes']), 'ok' => $summary['meetings']['without_minutes'] === []],
                ['label' => 'Saldo kas', 'value' => $summary['finance']['totals']['balance_label'], 'ok' => $summary['finance']['totals']['balance'] >= 0],
            ],
            'printed_at' => $this->time->format(now(), 'j F Y'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reportRow(User $viewer, Event $event, Division $division, ?DivisionReport $report): array
    {
        return [
            'id' => $division->id,
            'name' => $division->name,
            'can_write' => $this->authority->canWrite($viewer, $division),
            'save_url' => route('events.reports.save', [$event, $division]),
            'report' => $report === null ? null : [
                'summary' => $report->summary,
                'obstacles' => $report->obstacles,
                'recommendations' => $report->recommendations,
                'author' => $report->editor?->name,
                'updated_label' => $this->time->format($report->updated_at, 'j F Y H.i'),
                'photos' => $report->photos->map(fn (Document $photo): array => [
                    'id' => $photo->id,
                    'title' => $photo->title,
                    'url' => route('events.reports.photo', [$event, $division, $photo->id]),
                    'delete_url' => route('events.reports.photo.delete', [$event, $division, $photo->id]),
                    'path' => $photo->latestVersion?->path,
                ])->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionRow(Event $event, EventSession $session, ?SessionReport $report, bool $canWrite): array
    {
        return [
            'id' => $session->id,
            'title' => $session->title,
            'date_label' => $session->dateLabel(),
            'time_label' => $session->timeLabel(),
            'location' => $session->location ?? $event->venue?->name ?? $event->location_text,
            'can_write' => $canWrite,
            'save_url' => route('events.reports.session.save', [$event, $session]),
            'report' => $report === null ? null : [
                'attendance' => $report->attendance,
                'summary' => $report->summary,
                'notes' => $report->notes,
                'author' => $report->editor?->name,
                'updated_label' => $this->time->format($report->updated_at, 'j F Y H.i'),
                'photos' => $report->photos->map(fn (Document $photo): array => [
                    'id' => $photo->id,
                    'title' => $photo->title,
                    'url' => route('events.reports.session.photo', [$event, $session, $photo->id]),
                    'delete_url' => route('events.reports.session.photo.delete', [$event, $session, $photo->id]),
                    'path' => $photo->latestVersion?->path,
                ])->all(),
            ],
        ];
    }

    /**
     * Who served: the core team, then each top-level division with the people in it and below.
     *
     * @return array{core: list<array{role: string, kind: string, name: string}>, divisions: list<array{name: string, people: list<array{role: string, kind: string, name: string}>}>}
     */
    private function committee(Event $event): array
    {
        $assignments = $event->assignments()
            ->active()
            ->whereHas('membership', fn ($membership) => $membership->where('status', MembershipStatus::Active))
            ->with(['membership.user:id,name', 'committeeRole:id,name,kind,sort_order', 'division:id,parent_id,name'])
            ->get()
            ->sortBy(fn (EventRoleAssignment $assignment): string => str_pad((string) $assignment->committeeRole->sort_order, 6, '0', STR_PAD_LEFT).$assignment->membership->user->name);
        $person = fn (EventRoleAssignment $assignment): array => ['role' => $assignment->committeeRole->name, 'kind' => $assignment->committeeRole->kind->value, 'name' => $assignment->membership->user->name];
        $divisions = $event->divisions()->get(['id', 'parent_id', 'name', 'sort_order'])->keyBy('id');
        $rootIdOf = function (int $id) use ($divisions): int {
            while ($divisions[$id]->parent_id !== null) {
                $id = $divisions[$id]->parent_id;
            }

            return $id;
        };

        /** @var Collection<int, EventRoleAssignment> $inDivisions */
        $inDivisions = $assignments->whereNotNull('division_id');

        return [
            'core' => $assignments->whereNull('division_id')->map($person)->values()->all(),
            'divisions' => $divisions->whereNull('parent_id')->sortBy(fn (Division $division): string => str_pad((string) $division->sort_order, 6, '0', STR_PAD_LEFT).$division->name)
                ->map(fn (Division $division): array => [
                    'name' => $division->name,
                    'people' => $inDivisions->filter(fn (EventRoleAssignment $assignment): bool => $rootIdOf($assignment->division_id) === $division->id)->map($person)->values()->all(),
                ])
                ->values()
                ->all(),
        ];
    }
}
