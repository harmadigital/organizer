<?php

namespace App\Http\Requests\Meetings;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The minutes form saved as a draft: the same fields and limits as publishing, but anything may
 * still be empty or unfinished.
 */
class SaveMinutesDraftRequest extends SaveMinutesRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'minutes' => ['nullable', 'string', 'max:200000'],
            'action_items.*.title' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * An empty draft is allowed.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [];
    }

    /**
     * @return list<array{title: ?string, owner_membership_id: ?int, due_on: ?string}>
     */
    public function draftActionItems(): array
    {
        return array_map(fn (array $item): array => [
            'title' => filled($item['title'] ?? null) ? trim($item['title']) : null,
            'owner_membership_id' => filled($item['owner_membership_id'] ?? null) ? (int) $item['owner_membership_id'] : null,
            'due_on' => filled($item['due_on'] ?? null) ? $item['due_on'] : null,
        ], $this->validated('action_items') ?? []);
    }
}
