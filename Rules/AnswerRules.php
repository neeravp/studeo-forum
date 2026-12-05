<?php

declare(strict_types=1);

namespace Studeo\Forum\Rules;

final class AnswerRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'thread_id' => ['required', 'integer', 'min:1'],
            'author_id' => ['required', 'string', 'max:36'],
            'body' => ['required', 'string'],
        ];
    }
}
