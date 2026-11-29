<?php

namespace App\Models;

use App\Models\Concerns\RecordsEditors;
use Database\Factories\DivisionReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Laporan seksi: one per top-level division of an event, written in the evaluation phase.
 * Saved only through SaveDivisionReport; its photos are documents linked with purpose PHOTO.
 */
class DivisionReport extends Model
{
    /** @use HasFactory<DivisionReportFactory> */
    use HasFactory;

    use RecordsEditors;

    /**
     * Photos are linked documents with this purpose.
     */
    public const PHOTO = 'report_photo';

    /**
     * The event and division are set by SaveDivisionReport.
     *
     * @var array<int, string>
     */
    protected $fillable = ['summary', 'obstacles', 'recommendations'];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Division, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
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
