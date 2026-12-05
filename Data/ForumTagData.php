<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Support\OutputData;

final readonly class ForumTagData extends OutputData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public int $threads_count = 0,
    ) {}

    public static function fromModel(ForumTag $tag): self
    {
        return new self(
            id: $tag->id,
            name: $tag->name,
            slug: $tag->slug,
            threads_count: (int) ($tag->threads_count ?? 0),
        );
    }
}
