<?php

namespace App\Actions\Meetings;

use App\Models\Meeting;
use App\Models\MeetingMinutesDraft;
use App\Models\User;
use App\Services\RichText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keep the minutes form as it is, unfinished, so the writer can leave the page and carry on
 * later. A draft publishes nothing: no notice, no tasks from follow-ups, no minutes version.
 * There is one draft per meeting, shared by everyone who may write the minutes.
 *
 * Like SaveMinutes, it is refused when the minutes were published or changed since the form
 * was opened, so a draft never rests on minutes that are no longer current.
 */
class SaveMinutesDraft
{
    public function __construct(private RichText $richText) {}

    /**
     * @param  list<string>  $decisions
     * @param  list<array{title: ?string, owner_membership_id: ?int, due_on: ?string}>  $actionItems
     *
     * @throws ValidationException
     */
    public function handle(Meeting $meeting, ?string $minutes, array $decisions, array $actionItems, int $startedFromVersion, User $actor): MeetingMinutesDraft
    {
        $body = $this->richText->sanitize($minutes);

        return DB::transaction(function () use ($meeting, $body, $decisions, $actionItems, $startedFromVersion, $actor): MeetingMinutesDraft {
            $currentVersion = (int) Meeting::query()->whereKey($meeting->getKey())->lockForUpdate()->value('minutes_version');

            if ($currentVersion !== $startedFromVersion) {
                throw ValidationException::withMessages([
                    'minutes' => 'Notulen ini sudah disimpan atau diubah orang lain sejak Anda membukanya. Draf tidak disimpan. Salin tulisan Anda, muat ulang halaman, lalu periksa kembali.',
                ]);
            }

            $draft = MeetingMinutesDraft::query()->firstOrNew(['meeting_id' => $meeting->getKey()]);
            $draft->fill([
                'body' => $body,
                'decisions' => array_values($decisions),
                'action_items' => array_values($actionItems),
            ]);
            $draft->forceFill([
                'event_id' => $meeting->event_id,
                'meeting_id' => $meeting->getKey(),
                'based_on_version' => $currentVersion,
                'updated_by' => $actor->getKey(),
            ]);
            $draft->created_by ??= $actor->getKey();
            $draft->save();

            return $draft;
        });
    }
}
