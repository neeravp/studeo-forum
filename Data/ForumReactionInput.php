<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Support\InputData;

final readonly class ForumReactionInput extends InputData
{
    protected function __construct(
        public string $user_id,
        public string $reactable_type,
        public int $reactable_id,
        public string|ForumReactionType $type,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            user_id: (string) ($payload['user_id'] ?? ''),
            reactable_type: (string) ($payload['reactable_type'] ?? ''),
            reactable_id: (int) ($payload['reactable_id'] ?? 0),
            type: self::resolveType($payload['type'] ?? ''),
        );
    }

    private static function resolveType(mixed $value): string|ForumReactionType
    {
        return $value instanceof ForumReactionType ? $value : (string) $value;
    }
}
