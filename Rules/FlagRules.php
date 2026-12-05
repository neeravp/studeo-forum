<?php

declare(strict_types=1);

namespace Studeo\Forum\Rules;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;
use Studeo\Forum\Enums\ForumFlagReason;

final class FlagRules
{
    /**
     * @return array<string, list<string|Enum|In>>
     */
    public static function rules(): array
    {
        return [
            'user_id' => ['required', 'string', 'max:36'],
            'flaggable_type' => ['required', 'string', Rule::in(['post', 'answer', 'comment'])],
            'flaggable_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::enum(ForumFlagReason::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
