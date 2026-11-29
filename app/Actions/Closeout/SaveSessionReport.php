<?php

namespace App\Actions\Closeout;

use App\Models\Document;
use App\Models\Event;
use App\Models\EventSession;
use App\Models\SessionReport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes the laporan of one acara (one per acara, saved again to change it) and adds its
 * photos. Who may write it is CloseoutAuthority::canWriteGlobal(), checked by the caller.
 */
class SaveSessionReport
{
    public function __construct(
        private DocumentStorage $storage,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{attendance: ?int, summary: string, notes: ?string}  $attributes
     * @param  list<UploadedFile>  $photos
     */
    public function handle(Event $event, EventSession $session, array $attributes, array $photos, User $actor): SessionReport
    {
        $paths = array_map(fn (UploadedFile $file): string => $this->storage->put($event, $file), $photos);

        try {
            return DB::transaction(function () use ($event, $session, $attributes, $photos, $paths, $actor): SessionReport {
                $report = SessionReport::query()->firstOrNew(['event_session_id' => $session->getKey()]);
                $isNew = ! $report->exists;
                $report->event_id = $event->getKey();
                $report->event_session_id = $session->getKey();
                $report->created_by ??= $actor->getKey();
                $report->updated_by = $actor->getKey();
                $report->fill([
                    'attendance' => $attributes['attendance'],
                    'summary' => trim($attributes['summary']),
                    'notes' => filled($attributes['notes'] ?? null) ? trim($attributes['notes']) : null,
                ]);

                $changed = $report->getDirty();
                $before = $isNew ? [] : Arr::only($report->getRawOriginal(), array_keys($changed));
                $report->save();

                $photoNames = [];

                foreach ($photos as $index => $file) {
                    $document = Document::create([
                        'organization_id' => $event->organization_id,
                        'event_id' => $event->getKey(),
                        'title' => $this->storage->defaultTitle($file),
                        'category' => 'report',
                        'owner_user_id' => $actor->getKey(),
                    ]);
                    $this->storage->recordVersion($document, $file, $paths[$index], $actor);
                    $report->photos()->attach($document->getKey(), ['purpose' => SessionReport::PHOTO, 'linked_by' => $actor->getKey()]);
                    $photoNames[] = $file->getClientOriginalName();
                }

                if ($isNew || $changed !== [] || $photoNames !== []) {
                    $this->audit->record(
                        action: 'session-reports.'.($isNew ? 'created' : 'updated'),
                        auditable: $report,
                        before: $before,
                        after: [
                            ...Arr::except($changed, ['updated_at', 'created_at', 'updated_by', 'created_by', 'event_id', 'event_session_id']),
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
