<?php

namespace App\Models;

use App\Models\Concerns\RecordsEditors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Draf notulen: the minutes form as it was last left, not yet published. One per meeting,
 * written only by SaveMinutesDraft and removed when the minutes are published (SaveMinutes).
 */
class MeetingMinutesDraft extends Model
{
    use RecordsEditors;

    /**
     * The event, meeting and version are set by SaveMinutesDraft.
     *
     * @var array<int, string>
     */
    protected $fillable = ['body', 'decisions', 'action_items'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decisions' => 'array',
            'action_items' => 'array',
            'based_on_version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }
}
