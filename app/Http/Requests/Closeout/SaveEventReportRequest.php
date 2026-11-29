<?php

namespace App\Http\Requests\Closeout;

use App\Http\Requests\JsonFormRequest;
use App\Services\CloseoutAuthority;
use Illuminate\Contracts\Validation\ValidationRule;

class SaveEventReportRequest extends JsonFormRequest
{
    public function authorize(CloseoutAuthority $authority): bool
    {
        return $authority->canWriteGlobal($this->user(), $this->route('event'));
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'summary' => ['required', 'string', 'max:10000'],
            'achievements' => ['nullable', 'string', 'max:10000'],
            'obstacles' => ['nullable', 'string', 'max:10000'],
            'recommendations' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'summary.required' => 'Tuliskan ringkasan pelaksanaan event.',
        ];
    }

    /**
     * @return array{summary: string, achievements: ?string, obstacles: ?string, recommendations: ?string}
     */
    public function reportAttributes(): array
    {
        return [
            'summary' => (string) $this->validated('summary'),
            'achievements' => $this->validated('achievements'),
            'obstacles' => $this->validated('obstacles'),
            'recommendations' => $this->validated('recommendations'),
        ];
    }
}
