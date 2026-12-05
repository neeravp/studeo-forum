<?php

declare(strict_types=1);

namespace Studeo\Forum\Rules;

final class ImageRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'image' => ['required', 'file'],
        ];
    }
}
