<?php

namespace App\Actions\Events;

use App\Enums\TaskStatus;
use App\Enums\WorkProgramStatus;
use App\Models\BudgetItem;
use App\Models\Division;
use App\Models\Event;
use App\Models\EventRoleRule;
use App\Models\EventSession;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkProgram;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Starts next year's event from this one ("Salin untuk tahun depan").
 *
 * Copied: the event profile and objectives, the acara (moved by as many days as the new start
 * date moves the first one), the committee role rules, the divisions, the work programs (back
 * to draft, without a PIC), the tasks (open again, without people, results or files, deadlines
 * moved the same way) and the budget with its rincian. Not copied: the people, meetings,
 * kegiatan, money, documents and reports, since those belong to this year.
 */
class CopyEvent
{
    public function __construct(
        private SaveEvent $saveEvent,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, starts_on: string}  $attributes
     */
    public function handle(Event $source, array $attributes, User $actor): Event
    {
        return DB::transaction(function () use ($source, $attributes, $actor): Event {
            $source->loadMissing(['sessions', 'objectives']);
            $offset = (int) CarbonImmutable::parse($source->starts_on->toDateString())->diffInDays(CarbonImmutable::parse($attributes['starts_on']), false);
            $shift = fn (?CarbonInterface $date): ?string => $date === null ? null : CarbonImmutable::parse($date->toDateString())->addDays($offset)->toDateString();

            $event = $this->saveEvent->handle(new Event, [
                'name' => $attributes['name'],
                'event_category_id' => $source->event_category_id,
                'venue_id' => $source->venue_id,
                'organization_unit_id' => $source->organization_unit_id,
                'responsible_user_id' => $source->responsible_user_id,
                'theme' => $source->theme,
                'subtheme' => $source->subtheme,
                'description' => $source->description,
                'background' => $source->background,
                'target_participants' => $source->target_participants,
                'location_text' => $source->location_text,
                'budget_target_amount' => $source->budget_target_amount,
                'committee_starts_on' => $shift($source->committee_starts_on),
                'committee_ends_on' => $shift($source->committee_ends_on),
                'starts_on' => $shift($source->starts_on),
                'ends_on' => $shift($source->ends_on),
            ], $source->objectives->map(fn ($objective): array => [
                'type' => $objective->type->value,
                'description' => $objective->description,
                'target' => $objective->target,
            ])->all(), $actor, $source->sessions->map(fn (EventSession $session): array => [
                'title' => $session->title === $source->name ? null : $session->title,
                'starts_on' => $shift($session->starts_on),
                'ends_on' => $shift($session->ends_on),
                'starts_at' => $session->starts_at === null ? null : substr($session->starts_at, 0, 5),
                'ends_at' => $session->ends_at === null ? null : substr($session->ends_at, 0, 5),
                'location' => $session->location,
            ])->all());

            $this->copyRoleRules($source, $event);
            $divisionIds = $this->copyDivisions($source, $event);
            $programIds = $this->copyPrograms($source, $event, $divisionIds, $shift);
            $tasks = $this->copyTasks($source, $event, $divisionIds, $programIds, $shift);
            $budgetItems = $this->copyBudget($source, $event, $divisionIds);

            $this->audit->record(
                action: 'events.copied',
                auditable: $event,
                after: [
                    'copied_from' => $source->getKey(),
                    'divisions' => count($divisionIds),
                    'programs' => count($programIds),
                    'tasks' => $tasks,
                    'budget_items' => $budgetItems,
                ],
                eventId: $event->getKey(),
                organizationId: $event->organization_id,
                actor: $actor,
            );

            return $event;
        });
    }

    /**
     * Required and single-holder settings as they were in the source event.
     */
    private function copyRoleRules(Event $source, Event $event): void
    {
        $rules = $source->roleRules()->get()->keyBy('committee_role_id');

        $event->roleRules()->get()->each(function (EventRoleRule $rule) use ($rules): void {
            $sourceRule = $rules->get($rule->committee_role_id);

            if ($sourceRule !== null) {
                $rule->forceFill(['is_required' => $sourceRule->is_required, 'is_singleton' => $sourceRule->is_singleton])->save();
            }
        });
    }

    /**
     * @return array<int, int> New division id by source division id.
     */
    private function copyDivisions(Event $source, Event $event): array
    {
        $ids = [];
        $pending = $source->divisions()->orderBy('sort_order')->orderBy('id')->get();

        // Parents before their children.
        while ($pending->isNotEmpty()) {
            $ready = $pending->filter(fn (Division $division): bool => $division->parent_id === null || isset($ids[$division->parent_id]));

            if ($ready->isEmpty()) {
                break;
            }

            foreach ($ready as $division) {
                $copy = new Division([
                    'parent_id' => $division->parent_id === null ? null : $ids[$division->parent_id],
                    'division_template_id' => $division->division_template_id,
                    'name' => $division->name,
                    'description' => $division->description,
                    'responsibilities' => $division->responsibilities,
                    'sort_order' => $division->sort_order,
                ]);
                $copy->event_id = $event->getKey();
                $copy->save();
                $ids[$division->id] = $copy->id;
            }

            $pending = $pending->diffKeys($ready);
        }

        return $ids;
    }

    /**
     * @param  array<int, int>  $divisionIds
     * @return array<int, int> New program id by source program id.
     */
    private function copyPrograms(Event $source, Event $event, array $divisionIds, callable $shift): array
    {
        $ids = [];

        foreach ($source->programs()->where('status', '!=', WorkProgramStatus::Cancelled)->orderBy('sort_order')->orderBy('id')->get() as $program) {
            $copy = new WorkProgram([
                'division_id' => $program->division_id === null ? null : $divisionIds[$program->division_id] ?? null,
                'title' => $program->title,
                'objective' => $program->objective,
                'output' => $program->output,
                'indicator' => $program->indicator,
                'starts_on' => $shift($program->starts_on),
                'ends_on' => $shift($program->ends_on),
                'status' => WorkProgramStatus::Draft,
                'sort_order' => $program->sort_order,
            ]);
            $copy->event_id = $event->getKey();
            $copy->save();
            $ids[$program->id] = $copy->id;
        }

        return $ids;
    }

    /**
     * Tasks come back open: no owner, collaborators, result, files or comments.
     *
     * @param  array<int, int>  $divisionIds
     * @param  array<int, int>  $programIds
     */
    private function copyTasks(Event $source, Event $event, array $divisionIds, array $programIds, callable $shift): int
    {
        $ids = [];
        $tasks = $source->tasks()->where('status', '!=', TaskStatus::Cancelled)->orderByRaw('parent_id is not null')->orderBy('id')->get();

        foreach ($tasks as $task) {
            if ($task->parent_id !== null && ! isset($ids[$task->parent_id])) {
                continue;
            }

            $copy = new Task([
                'division_id' => $task->division_id === null ? null : $divisionIds[$task->division_id] ?? null,
                'work_program_id' => $task->work_program_id === null ? null : $programIds[$task->work_program_id] ?? null,
                'parent_id' => $task->parent_id === null ? null : $ids[$task->parent_id],
                'title' => $task->title,
                'description' => $task->description,
                'priority' => $task->priority,
                'starts_on' => $shift($task->starts_on),
                'due_on' => $shift($task->due_on),
                'weight' => $task->weight,
            ]);
            $copy->event_id = $event->getKey();
            $copy->save();
            $ids[$task->id] = $copy->id;
        }

        return count($ids);
    }

    /**
     * @param  array<int, int>  $divisionIds
     */
    private function copyBudget(Event $source, Event $event, array $divisionIds): int
    {
        $ids = [];
        $items = $source->budgetItems()->orderByRaw('parent_id is not null')->orderBy('sort_order')->orderBy('id')->get();

        foreach ($items as $item) {
            $copy = new BudgetItem($item->only(['title', 'quantity', 'unit', 'unit_price', 'amount', 'notes', 'sort_order']));
            $copy->event_id = $event->getKey();
            $copy->division_id = $item->division_id === null ? null : $divisionIds[$item->division_id] ?? null;
            $copy->parent_id = $item->parent_id === null ? null : $ids[$item->parent_id] ?? null;
            $copy->save();
            $ids[$item->id] = $copy->id;
        }

        return count($ids);
    }
}
