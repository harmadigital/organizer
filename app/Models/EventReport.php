<?php

namespace App\Models;

use App\Models\Concerns\RecordsEditors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan umum: the whole event in a few paragraphs. One per event, saved only through
 * SaveEventReport.
 */
class EventReport extends Model
{
    use RecordsEditors;

    /**
     * The event is set by SaveEventReport.
     *
     * @var array<int, string>
     */
    protected $fillable = ['summary', 'achievements', 'obstacles', 'recommendations'];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
