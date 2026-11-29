<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\EventSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One acara in an event's rangkaian, for example "Jumat Agung" in "Paskah 2027". Saved only
 * through SaveEvent, which also keeps the event's starts_on and ends_on equal to the first
 * and last day of its acara.
 *
 * ends_on equals starts_on for a one-day acara. Times are optional.
 */
class EventSession extends Model
{
    /** @use HasFactory<EventSessionFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable. The event is set by SaveEvent.
     *
     * @var array<int, string>
     */
    protected $fillable = ['title', 'starts_on', 'ends_on', 'starts_at', 'ends_at', 'location', 'sort_order'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'sort_order' => 'integer',
        ];
    }

    public function lastsSeveralDays(): bool
    {
        return ! $this->ends_on->isSameDay($this->starts_on);
    }

    /**
     * "Jumat, 26 Maret 2027", or "Jumat, 9 Juli 2027 – Minggu, 11 Juli 2027" for several days.
     */
    public function dateLabel(): string
    {
        $format = fn (CarbonInterface $day): string => $day->locale('id')->translatedFormat('l, j F Y');

        return $this->lastsSeveralDays() ? $format($this->starts_on).' – '.$format($this->ends_on) : $format($this->starts_on);
    }

    /**
     * "19.00–21.00", "19.00", or null without a start time.
     */
    public function timeLabel(): ?string
    {
        if ($this->starts_at === null) {
            return null;
        }

        $format = fn (string $time): string => str_replace(':', '.', substr($time, 0, 5));

        return $this->ends_at === null ? $format($this->starts_at) : $format($this->starts_at).'–'.$format($this->ends_at);
    }

    public function isPast(CarbonInterface $today): bool
    {
        return $this->ends_on->lt($today->copy()->startOfDay());
    }

    public function isToday(CarbonInterface $today): bool
    {
        return ! $this->starts_on->gt($today) && ! $this->ends_on->lt($today->copy()->startOfDay());
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
