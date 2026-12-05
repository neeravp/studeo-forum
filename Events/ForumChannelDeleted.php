<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumChannelDeleted
{
    public function __construct(
        public int $channelId,
        public string $slug,
        public string $actorId,
    ) {}
}
