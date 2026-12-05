<?php

declare(strict_types=1);

namespace Studeo\Forum\Rules;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Studeo\Forum\Enums\ForumPostStatus;

final class CommentRules
{
    /**
     * @return array<string, list<string|Enum>>
     */
    public static function rules(): array
    {
        return [
            'post_id' => ['nullable', 'required_without:answer_id', 'integer', 'min:1'],
            'answer_id' => ['nullable', 'required_without:post_id', 'integer', 'min:1'],
            'author_id' => ['required', 'string', 'max:36'],
            'body' => ['required', 'string'],
            'status' => ['nullable', Rule::enum(ForumPostStatus::class)],
        ];
    }
}
