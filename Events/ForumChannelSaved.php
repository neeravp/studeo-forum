<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumChannelSaved
{
    public function __construct(
        public int $channelId,
        public string $slug,
        public string $actorId,
        public bool $isCreated,
    ) {}
}
