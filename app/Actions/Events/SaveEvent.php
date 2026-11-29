<?php

namespace App\Actions\Events;

use App\Enums\EventPhase;
use App\Enums\EventStatus;
use App\Models\CommitteeRole;
use App\Models\Event;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CommitteeOverlap;
use App\Services\CurrentOrganization;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveEvent
{
    public function __construct(
        private AuditLogger $audit,
        private CurrentOrganization $organization,
        private CommitteeOverlap $overlap,
    ) {}

    /**
     * Create or update an event with its rangkaian acara, goals, targets and success indicators.
     *
     * The event's starts_on and ends_on always follow its acara: the first and the last day.
     * An acara without a name takes the event name. Without $sessions an existing event keeps
     * its acara, and a new one gets a single acara from starts_on and ends_on.
     *
     * A new event starts as a draft and takes its own copy of the organization's
     * committee role rules, so later changes to those defaults do not touch it.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{type: string, description: string, target: ?string}>  $objectives
     * @param  list<array{title: ?string, starts_on: string, ends_on: ?string, starts_at: ?string, ends_at: ?string, location: ?string}>|null  $sessions
     */
    public function handle(Event $event, array $attributes, array $objectives, User $actor, ?array $sessions = null): Event
    {
        return DB::transaction(function () use ($event, $attributes, $objectives, $actor, $sessions): Event {
            $isNew = ! $event->exists;

            if ($sessions === null && $isNew) {
                $sessions = [['title' => null, 'starts_on' => $attributes['starts_on'], 'ends_on' => $attributes['ends_on'] ?? null, 'starts_at' => null, 'ends_at' => null, 'location' => null]];
            }

            if ($sessions !== null) {
                $sessions = $this->normalizeSessions($sessions, (string) ($attributes['name'] ?? $event->name));
                $attributes['starts_on'] = collect($sessions)->min('starts_on');
                $attributes['ends_on'] = collect($sessions)->max('ends_on');
            }

            $organization = $this->organization->get();

            if ($isNew) {
                $event->organization_id = $organization->getKey();
                $event->currency_code = $organization->currency_code;
            }

            $event->fill($attributes);
            $this->guardOverlappingMembers($event);
            $event->code = filled($attributes['code'] ?? null) ? $attributes['code'] : ($event->code ?? $this->nextCode($event));

            $changed = $event->getDirty();
            $before = $isNew ? [] : Arr::only($event->getRawOriginal(), array_keys($changed));
            $objectivesBefore = $isNew ? [] : $this->objectivesOf($event);
            $sessionsBefore = $isNew ? [] : $this->sessionsOf($event);

            $event->save();
            $this->syncObjectives($event, $objectives);
            $objectivesAfter = $this->objectivesOf($event);

            if ($sessions !== null) {
                $this->syncSessions($event, $sessions);
            }

            $sessionsAfter = $this->sessionsOf($event);

            if ($isNew) {
                $this->copyRoleRules($event);
                $event->statusHistories()->create([
                    'to_status' => EventStatus::Draft,
                    'to_phase' => EventPhase::Initiation,
                    'reason' => 'Event dibuat.',
                    'actor_user_id' => $actor->getKey(),
                ]);
            }

            if ($isNew || $changed !== [] || $objectivesBefore !== $objectivesAfter || $sessionsBefore !== $sessionsAfter) {
                $this->audit->record(
                    action: 'events.'.($isNew ? 'created' : 'updated'),
                    auditable: $event,
                    before: $isNew ? [] : [...$before, 'objectives' => $objectivesBefore, 'sessions' => $sessionsBefore],
                    after: [...$changed, 'objectives' => $objectivesAfter, 'sessions' => $sessionsAfter],
                    eventId: $event->getKey(),
                    organizationId: $event->organization_id,
                    actor: $actor,
                );
            }

            return $event;
        });
    }

    /**
     * Names, end dates and times as they are stored, in date order.
     *
     * @param  list<array{title: ?string, starts_on: string, ends_on: ?string, starts_at: ?string, ends_at: ?string, location: ?string}>  $sessions
     * @return list<array{title: string, starts_on: string, ends_on: string, starts_at: ?string, ends_at: ?string, location: ?string}>
     */
    private function normalizeSessions(array $sessions, string $eventName): array
    {
        return collect($sessions)
            ->map(function (array $session) use ($eventName): array {
                $endsOn = filled($session['ends_on'] ?? null) ? $session['ends_on'] : $session['starts_on'];
                $isOneDay = $endsOn === $session['starts_on'];

                return [
                    'id' => $session['id'] ?? null,
                    'title' => mb_substr(filled($session['title'] ?? null) ? $session['title'] : $eventName, 0, 150),
                    'starts_on' => $session['starts_on'],
                    'ends_on' => $endsOn,
                    'starts_at' => filled($session['starts_at'] ?? null) ? substr($session['starts_at'], 0, 5) : null,
                    'ends_at' => $isOneDay && filled($session['ends_at'] ?? null) ? substr($session['ends_at'], 0, 5) : null,
                    'location' => $session['location'] ?? null,
                ];
            })
            ->sortBy(fn (array $session): string => $session['starts_on'].' '.($session['starts_at'] ?? ''))
            ->values()
            ->all();
    }

    /**
     * @param  list<array{title: string, starts_on: string, ends_on: string, starts_at: ?string, ends_at: ?string, location: ?string}>  $sessions
     */
    private function syncSessions(Event $event, array $sessions): void
    {
        // Acara keep their row (and their laporan) when the event is edited: a known id is
        // updated in place, a new row is added, and only acara left out of the form are removed.
        $existing = $event->sessions()->get()->keyBy('id');
        $kept = [];

        foreach ($sessions as $position => $session) {
            $attributes = [...Arr::except($session, 'id'), 'sort_order' => $position];
            $row = $existing->get($session['id'] ?? 0);

            if ($row !== null) {
                $row->update($attributes);
                $kept[] = $row->id;
            } else {
                $kept[] = $event->sessions()->create($attributes)->id;
            }
        }

        $event->sessions()->whereNotIn('id', $kept)->delete();
    }

    /**
     * @return list<array{title: string, starts_on: string, ends_on: string, starts_at: ?string, ends_at: ?string, location: ?string}>
     */
    private function sessionsOf(Event $event): array
    {
        return $event->sessions()->get()
            ->map(fn ($session): array => [
                'title' => $session->title,
                'starts_on' => $session->starts_on->toDateString(),
                'ends_on' => $session->ends_on->toDateString(),
                'starts_at' => $session->starts_at === null ? null : substr($session->starts_at, 0, 5),
                'ends_at' => $session->ends_at === null ? null : substr($session->ends_at, 0, 5),
                'location' => $session->location,
            ])
            ->all();
    }

    /**
     * @param  list<array{type: string, description: string, target: ?string}>  $objectives
     */
    private function syncObjectives(Event $event, array $objectives): void
    {
        $event->objectives()->delete();

        foreach (array_values($objectives) as $position => $objective) {
            $event->objectives()->create([
                'type' => $objective['type'],
                'description' => $objective['description'],
                'target' => $objective['target'] ?? null,
                'sort_order' => $position,
            ]);
        }
    }

    /**
     * @return list<array{type: string, description: string, target: ?string}>
     */
    private function objectivesOf(Event $event): array
    {
        return $event->objectives()->get()
            ->map(fn ($objective): array => [
                'type' => $objective->type->value,
                'description' => $objective->description,
                'target' => $objective->target,
            ])
            ->all();
    }

    /**
     * New dates must not make the committee serve on two events at once: refused when a member
     * of this event serves in another running event that the new dates overlap.
     *
     * @throws ValidationException
     */
    private function guardOverlappingMembers(Event $event): void
    {
        if (! $event->exists || ! $event->isDirty(['starts_on', 'ends_on'])) {
            return;
        }

        $clashes = $this->overlap->clashesForMembersOf($event, $event->starts_on->toDateString(), $event->ends_on->toDateString());

        if ($clashes->isNotEmpty()) {
            throw ValidationException::withMessages([
                'sessions' => 'Tanggal baru bertabrakan dengan event lain anggota panitia: '
                    .$clashes->take(5)->map(fn ($clash): string => $clash->user->name.' ('.$clash->event->name.', '.$clash->event->dateRangeLabel().')')->join(', ')
                    .($clashes->count() > 5 ? ', dan '.($clashes->count() - 5).' lainnya' : '')
                    .'. Satu orang hanya boleh menjadi panitia di satu event pada waktu yang sama.',
            ]);
        }
    }

    private function copyRoleRules(Event $event): void
    {
        CommitteeRole::query()
            ->forOrganization($event->organization_id)
            ->active()
            ->get()
            ->each(fn (CommitteeRole $role) => $event->roleRules()->create([
                'committee_role_id' => $role->getKey(),
                'is_required' => $role->is_required_default,
                'is_singleton' => $role->is_singleton_default,
            ]));
    }

    /**
     * EVT-<year of the event>-<three digit sequence within that year>.
     */
    private function nextCode(Event $event): string
    {
        $year = $event->starts_on?->format('Y') ?? now()->format('Y');
        $prefix = "EVT-{$year}-";

        $usedCodes = Event::query()
            ->forOrganization($event->organization_id)
            ->where('code', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('code');

        $sequence = $usedCodes
            ->map(fn (string $code): int => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        do {
            $code = $prefix.str_pad((string) ++$sequence, 3, '0', STR_PAD_LEFT);
        } while ($usedCodes->contains($code));

        return $code;
    }
}
