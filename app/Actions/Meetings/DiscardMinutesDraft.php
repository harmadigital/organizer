<?php

namespace App\Actions\Meetings;

use App\Models\Meeting;

/**
 * Throw away the unpublished draft of a meeting's minutes; the published minutes stay as they are.
 */
class DiscardMinutesDraft
{
    public function handle(Meeting $meeting): void
    {
        $meeting->minutesDraft()->delete();
    }
}
