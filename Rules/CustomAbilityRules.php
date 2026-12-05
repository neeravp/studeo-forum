<?php

declare(strict_types=1);

namespace Studeo\Forum\Rules;

final class CustomAbilityRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'key' => [
                'required',
                'string',
                'max:100',
                'regex:/\Aapp\.forum\.[a-z0-9]+(?:[._-][a-z0-9]+)*\z/',
            ],
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'enabled' => ['boolean'],
        ];
    }
}
