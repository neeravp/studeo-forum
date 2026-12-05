<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Support\InputData;

final readonly class ForumFlagInput extends InputData
{
    protected function __construct(
        public string $user_id,
        public string $flaggable_type,
        public int $flaggable_id,
        public string|ForumFlagReason $reason,
        public ?string $notes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            user_id: (string) ($payload['user_id'] ?? ''),
            flaggable_type: (string) ($payload['flaggable_type'] ?? ''),
            flaggable_id: (int) ($payload['flaggable_id'] ?? 0),
            reason: self::resolveReason($payload['reason'] ?? ''),
            notes: self::nullableString($payload['notes'] ?? null),
        );
    }

    private static function resolveReason(mixed $value): string|ForumFlagReason
    {
        return $value instanceof ForumFlagReason ? $value : (string) $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
