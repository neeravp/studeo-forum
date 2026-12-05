<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Support\OutputData;

final readonly class ForumChannelData extends OutputData
{
    public function __construct(
        public string $name,
        public ?string $slug = null,
        public ?string $description = null,
        public int $order = 0,
        public ?int $id = null,
        public int $threads_count = 0,
        public bool $is_pinned = false,
        public bool $is_enabled = true,
    ) {}

    public static function fromModel(ForumChannel $channel): self
    {
        return new self(
            name: $channel->name,
            slug: $channel->slug,
            description: $channel->description,
            order: (int) ($channel->order ?? 0),
            id: $channel->id,
            threads_count: (int) ($channel->threads_count ?? 0),
            is_pinned: (bool) ($channel->is_pinned ?? false),
            is_enabled: (bool) ($channel->is_enabled ?? true),
        );
    }
}
