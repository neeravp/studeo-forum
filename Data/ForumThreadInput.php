<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Support\InputData;

final readonly class ForumThreadInput extends InputData
{
    /**
     * @param  list<string>  $tags
     */
    protected function __construct(
        public int $channel_id,
        public string $author_id,
        public string $title,
        public string $body,
        public ?string $slug = null,
        public array $tags = [],
        public bool $is_pinned = false,
        public bool $is_locked = false,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            channel_id: (int) ($payload['channel_id'] ?? 0),
            author_id: (string) ($payload['author_id'] ?? ''),
            title: (string) ($payload['title'] ?? ''),
            body: (string) ($payload['body'] ?? ''),
            slug: self::nullableString($payload['slug'] ?? null),
            tags: self::extractTags($payload['tags'] ?? []),
            is_pinned: (bool) ($payload['is_pinned'] ?? false),
            is_locked: (bool) ($payload['is_locked'] ?? false),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * @return list<string>
     */
    private static function extractTags(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn (mixed $tag): bool => is_string($tag)));
    }
}
