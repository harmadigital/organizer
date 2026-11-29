<?php

namespace App\Http\Requests\Events;

use App\Http\Requests\JsonFormRequest;
use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * "Salin untuk tahun depan": the new event's name and the day its first acara starts.
 */
class CopyEventRequest extends JsonFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Event::class) && $this->user()->can('view', $this->route('event'));
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama event',
            'starts_on' => 'tanggal mulai',
        ];
    }

    /**
     * @return array{name: string, starts_on: string}
     */
    public function copyAttributes(): array
    {
        return ['name' => trim((string) $this->validated('name')), 'starts_on' => (string) $this->validated('starts_on')];
    }
}
