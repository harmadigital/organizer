<?php

namespace App\Models;

use App\Models\Concerns\RecordsEditors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Laporan acara: how one acara of the rangkaian went. Saved only through SaveSessionReport;
 * its photos are documents linked with purpose PHOTO.
 */
class SessionReport extends Model
{
    use RecordsEditors;

    public const PHOTO = 'session_photo';

    /**
     * The event and acara are set by SaveSessionReport.
     *
     * @var array<int, string>
     */
    protected $fillable = ['attendance', 'summary', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['attendance' => 'integer'];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<EventSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(EventSession::class, 'event_session_id');
    }

    /**
     * @return MorphToMany<Document, $this>
     */
    public function photos(): MorphToMany
    {
        return $this->morphToMany(Document::class, 'linkable', 'document_links')
            ->wherePivot('purpose', self::PHOTO)
            ->withPivot(['purpose', 'linked_by'])
            ->withTimestamps();
    }
}
