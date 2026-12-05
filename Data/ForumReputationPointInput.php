<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Support\InputData;

final readonly class ForumReputationPointInput extends InputData
{
    protected function __construct(
        public string $user_id,
        public int $points,
        public string $action,
        public ?string $reference_type = null,
        public ?int $reference_id = null,
        public ?string $actor_id = null,
        public bool $is_reversal = false,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            user_id: (string) ($payload['user_id'] ?? ''),
            points: (int) ($payload['points'] ?? 0),
            action: (string) ($payload['action'] ?? ''),
            reference_type: self::nullableString($payload['reference_type'] ?? null),
            reference_id: self::nullableInt($payload['reference_id'] ?? null),
            actor_id: self::nullableString($payload['actor_id'] ?? null),
            is_reversal: (bool) ($payload['is_reversal'] ?? false),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
