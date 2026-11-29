<?php

namespace App\Http\Requests\Events;

use App\Enums\ObjectiveType;
use App\Enums\UserStatus;
use App\Http\Requests\JsonFormRequest;
use App\Models\Event;
use App\Services\CurrentOrganization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Access is checked by the controller through EventPolicy (create or update).
 */
class SaveEventRequest extends JsonFormRequest
{
    public const MAX_SESSIONS = 30;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $digitsOnly = fn (string $field): ?string => $this->filled($field)
            ? (preg_replace('/\D+/', '', (string) $this->input($field)) ?: null)
            : null;

        $this->merge([
            'code' => $this->filled('code') ? mb_strtoupper($this->string('code')->trim()->value()) : null,
            'budget_target_amount' => $digitsOnly('budget_target_amount'),
            'target_participants' => $digitsOnly('target_participants'),
            'objectives' => array_values(array_filter(
                (array) $this->input('objectives', []),
                fn ($objective): bool => is_array($objective) && filled($objective['description'] ?? null),
            )),
            // Rows left completely empty are ignored; a row needs at least a name or a date.
            'sessions' => array_values(array_filter(
                (array) $this->input('sessions', []),
                fn ($session): bool => is_array($session) && (filled($session['title'] ?? null) || filled($session['starts_on'] ?? null)),
            )),
        ]);
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        $organizationId = app(CurrentOrganization::class)->id();
        $inOrganization = fn (string $table) => Rule::exists($table, 'id')->where('organization_id', $organizationId);
        $event = $this->route('event');

        return [
            'name' => ['required', 'string', 'max:200'],
            'code' => [
                'nullable',
                'string',
                'max:30',
                'regex:/^[A-Z0-9][A-Z0-9._-]*$/',
                Rule::unique('events', 'code')->where('organization_id', $organizationId)->ignore($event instanceof Event ? $event : null),
            ],
            'event_category_id' => ['nullable', 'integer', $inOrganization('event_categories')],
            'theme' => ['nullable', 'string', 'max:255'],
            'subtheme' => ['nullable', 'string', 'max:255'],
            'sessions' => ['required', 'array', 'min:1', 'max:'.self::MAX_SESSIONS],
            'sessions.*.id' => ['nullable', 'integer'],
            'sessions.*.title' => ['nullable', 'string', 'max:150'],
            'sessions.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'sessions.*.ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:sessions.*.starts_on'],
            'sessions.*.starts_at' => ['nullable', 'date_format:H:i', 'required_with:sessions.*.ends_at'],
            'sessions.*.ends_at' => ['nullable', 'date_format:H:i', function (string $attribute, mixed $value, Closure $fail): void {
                $session = $this->input('sessions.'.explode('.', $attribute)[1], []);
                $isOneDay = blank($session['ends_on'] ?? null) || ($session['ends_on'] ?? null) === ($session['starts_on'] ?? null);

                if ($isOneDay && filled($session['starts_at'] ?? null) && $value <= $session['starts_at']) {
                    $fail('Jam selesai harus setelah jam mulai.');
                }
            }],
            'sessions.*.location' => ['nullable', 'string', 'max:200'],
            'committee_starts_on' => ['nullable', 'date', function (string $attribute, mixed $value, Closure $fail): void {
                $lastDay = collect($this->input('sessions', []))->map(fn ($session) => $session['ends_on'] ?? null ?: ($session['starts_on'] ?? null))->filter()->max();

                if ($lastDay !== null && $value > $lastDay) {
                    $fail('Masa kepanitiaan harus dimulai sebelum event berakhir.');
                }
            }],
            'committee_ends_on' => ['nullable', 'date', 'after_or_equal:committee_starts_on'],
            'venue_id' => ['nullable', 'integer', $inOrganization('venues')],
            'location_text' => ['nullable', 'string', 'max:255'],
            'organization_unit_id' => ['nullable', 'integer', $inOrganization('organization_units')],
            'responsible_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('status', UserStatus::Active->value)],
            'target_participants' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'budget_target_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999999'],
            'description' => ['nullable', 'string', 'max:5000'],
            'background' => ['nullable', 'string', 'max:5000'],
            'objectives' => ['array', 'max:30'],
            'objectives.*.type' => ['required', Rule::enum(ObjectiveType::class)],
            'objectives.*.description' => ['required', 'string', 'max:1000'],
            'objectives.*.target' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Kode event hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
            'code.unique' => 'Kode event ini sudah dipakai event lain.',
            'sessions.required' => 'Tambahkan minimal satu acara dengan tanggalnya.',
            'sessions.max' => 'Rangkaian acara paling banyak '.self::MAX_SESSIONS.' acara.',
            'sessions.*.starts_on.required' => 'Tanggal acara wajib diisi.',
            'sessions.*.starts_on.date_format' => 'Pilih tanggal acara.',
            'sessions.*.ends_on.after_or_equal' => 'Sampai tanggal tidak boleh sebelum tanggal acara.',
            'sessions.*.starts_at.required_with' => 'Isi jam mulai bila jam selesai diisi.',
            'sessions.*.starts_at.date_format' => 'Pilih jam mulai, misalnya 19:00.',
            'sessions.*.ends_at.date_format' => 'Pilih jam selesai, misalnya 21:00.',
            'committee_ends_on.after_or_equal' => 'Akhir masa kepanitiaan tidak boleh sebelum awalnya.',
            'objectives.*.description.required' => 'Uraian tujuan atau indikator wajib diisi.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama event',
            'code' => 'kode event',
            'event_category_id' => 'kategori',
            'theme' => 'tema',
            'subtheme' => 'subtema',
            'sessions' => 'rangkaian acara',
            'sessions.*.title' => 'nama acara',
            'sessions.*.location' => 'tempat acara',
            'committee_starts_on' => 'awal masa kepanitiaan',
            'committee_ends_on' => 'akhir masa kepanitiaan',
            'venue_id' => 'venue',
            'location_text' => 'lokasi lain',
            'organization_unit_id' => 'unit penanggung jawab',
            'responsible_user_id' => 'penanggung jawab',
            'target_participants' => 'target peserta',
            'budget_target_amount' => 'target anggaran',
            'description' => 'deskripsi',
            'background' => 'latar belakang',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function eventAttributes(): array
    {
        return $this->safe()->except(['objectives', 'sessions']);
    }

    /**
     * The rangkaian acara as SaveEvent takes it: an empty name becomes the event name there,
     * an empty end date the start date.
     *
     * @return list<array{title: ?string, starts_on: string, ends_on: ?string, starts_at: ?string, ends_at: ?string, location: ?string}>
     */
    public function sessions(): array
    {
        return array_map(fn (array $session): array => [
            'id' => filled($session['id'] ?? null) ? (int) $session['id'] : null,
            'title' => filled($session['title'] ?? null) ? trim($session['title']) : null,
            'starts_on' => $session['starts_on'],
            'ends_on' => $session['ends_on'] ?? null,
            'starts_at' => $session['starts_at'] ?? null,
            'ends_at' => $session['ends_at'] ?? null,
            'location' => filled($session['location'] ?? null) ? trim($session['location']) : null,
        ], $this->validated('sessions', []));
    }

    /**
     * @return list<array{type: string, description: string, target: ?string}>
     */
    public function objectives(): array
    {
        return array_map(fn (array $objective): array => [
            'type' => $objective['type'],
            'description' => $objective['description'],
            'target' => $objective['target'] ?? null,
        ], $this->validated('objectives', []));
    }
}
