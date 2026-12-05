<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Support\InputData;

final readonly class ForumCommentInput extends InputData
{
    protected function __construct(
        public string $author_id,
        public string $body,
        public ?int $post_id = null,
        public ?int $answer_id = null,
        public string|ForumPostStatus $status = ForumPostStatus::Active,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            author_id: (string) ($payload['author_id'] ?? ''),
            body: (string) ($payload['body'] ?? ''),
            post_id: self::nullableInt($payload['post_id'] ?? null),
            answer_id: self::nullableInt($payload['answer_id'] ?? null),
            status: self::resolveStatus($payload['status'] ?? null),
        );
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function resolveStatus(mixed $value): string|ForumPostStatus
    {
        if ($value instanceof ForumPostStatus) {
            return $value;
        }

        if (self::isNonEmptyString($value)) {
            return $value;
        }

        return ForumPostStatus::Active;
    }

    /**
     * @phpstan-assert-if-true string $value
     */
    private static function isNonEmptyString(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
