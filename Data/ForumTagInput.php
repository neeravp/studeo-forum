<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Support\InputData;

final readonly class ForumTagInput extends InputData
{
    protected function __construct(
        public string $name,
        public ?string $slug = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            name: (string) ($payload['name'] ?? ''),
            slug: self::nullableString($payload['slug'] ?? null),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
