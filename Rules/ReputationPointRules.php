<?php

declare(strict_types=1);

namespace Studeo\Forum\Rules;

final class ReputationPointRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'user_id' => ['required', 'string', 'max:36'],
            'points' => ['required', 'integer'],
            'action' => ['required', 'string', 'max:50'],
            'reference_type' => ['nullable', 'string', 'max:30'],
            'reference_id' => ['nullable', 'integer', 'min:1'],
            'actor_id' => ['nullable', 'string', 'max:36'],
            'is_reversal' => ['sometimes', 'boolean'],
        ];
    }
}
