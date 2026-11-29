<?php

namespace App\Actions\Closeout;

use App\Models\Event;
use App\Models\EventReport;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Writes the laporan umum of an event (one per event, saved again to change it). Who may
 * write it is CloseoutAuthority::canWriteGlobal(), checked by the caller.
 */
class SaveEventReport
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array{summary: string, achievements: ?string, obstacles: ?string, recommendations: ?string}  $attributes
     */
    public function handle(Event $event, array $attributes, User $actor): EventReport
    {
        return DB::transaction(function () use ($event, $attributes, $actor): EventReport {
            $report = EventReport::query()->firstOrNew(['event_id' => $event->getKey()]);
            $isNew = ! $report->exists;
            $report->event_id = $event->getKey();
            $report->created_by ??= $actor->getKey();
            $report->updated_by = $actor->getKey();
            $report->fill(array_map(
                fn (?string $value): ?string => filled($value) ? trim($value) : null,
                Arr::only($attributes, ['summary', 'achievements', 'obstacles', 'recommendations']),
            ));

            $changed = $report->getDirty();
            $before = $isNew ? [] : Arr::only($report->getRawOriginal(), array_keys($changed));
            $report->save();

            if ($isNew || $changed !== []) {
                $this->audit->record(
                    action: 'event-reports.'.($isNew ? 'created' : 'updated'),
                    auditable: $report,
                    before: $before,
                    after: Arr::except($changed, ['updated_at', 'created_at', 'updated_by', 'created_by', 'event_id']),
                    eventId: $event->getKey(),
                    organizationId: $event->organization_id,
                    actor: $actor,
                );
            }

            return $report;
        });
    }
}
