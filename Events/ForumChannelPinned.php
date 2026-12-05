<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumChannelPinned
{
    public function __construct(
        public int $channelId,
        public string $actorId,
        public bool $isPinned,
    ) {}
}
