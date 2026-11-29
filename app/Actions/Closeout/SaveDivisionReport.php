<?php

namespace App\Actions\Closeout;

use App\Models\Division;
use App\Models\DivisionReport;
use App\Models\Document;
use App\Models\Event;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes the laporan seksi of a top-level division (one per division, saved again to change
 * it) and adds its photos. Who may write it is CloseoutAuthority, checked by the caller.
 */
class SaveDivisionReport
{
    public function __construct(
        private DocumentStorage $storage,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{summary: string, obstacles?: ?string, recommendations?: ?string}  $attributes
     * @param  list<UploadedFile>  $photos
     */
    public function handle(Event $event, Division $division, array $attributes, array $photos, User $actor): DivisionReport
    {
        $paths = array_map(fn (UploadedFile $file): string => $this->storage->put($event, $file), $photos);

        try {
            return DB::transaction(function () use ($event, $division, $attributes, $photos, $paths, $actor): DivisionReport {
                $report = DivisionReport::query()->firstOrNew(['event_id' => $event->getKey(), 'division_id' => $division->getKey()]);
                $isNew = ! $report->exists;
                $report->event_id = $event->getKey();
                $report->division_id = $division->getKey();
                $report->created_by ??= $actor->getKey();
                $report->updated_by = $actor->getKey();
                $report->fill([
                    'summary' => trim($attributes['summary']),
                    'obstacles' => filled($attributes['obstacles'] ?? null) ? trim($attributes['obstacles']) : null,
                    'recommendations' => filled($attributes['recommendations'] ?? null) ? trim($attributes['recommendations']) : null,
                ]);

                $changed = $report->getDirty();
                $before = $isNew ? [] : Arr::only($report->getRawOriginal(), array_keys($changed));
                $report->save();

                $photoNames = [];

                foreach ($photos as $index => $file) {
                    $document = Document::create([
                        'organization_id' => $event->organization_id,
                        'event_id' => $event->getKey(),
                        'division_id' => $division->getKey(),
                        'title' => $this->storage->defaultTitle($file),
                        'category' => 'report',
                        'owner_user_id' => $actor->getKey(),
                    ]);
                    $this->storage->recordVersion($document, $file, $paths[$index], $actor);
                    $report->photos()->attach($document->getKey(), ['purpose' => DivisionReport::PHOTO, 'linked_by' => $actor->getKey()]);
                    $photoNames[] = $file->getClientOriginalName();
                }

                if ($isNew || $changed !== [] || $photoNames !== []) {
                    $this->audit->record(
                        action: 'division-reports.'.($isNew ? 'created' : 'updated'),
                        auditable: $report,
                        before: $before,
                        after: [
                            ...Arr::except($changed, ['updated_at', 'created_at', 'updated_by', 'created_by', 'event_id', 'division_id']),
                            ...($photoNames === [] ? [] : ['photos' => $photoNames]),
                        ],
                        eventId: $event->getKey(),
                        organizationId: $event->organization_id,
                        actor: $actor,
                    );
                }

                return $report;
            });
        } catch (Throwable $exception) {
            $this->storage->forget($paths);

            throw $exception;
        }
    }
}
