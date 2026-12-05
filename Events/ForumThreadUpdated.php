<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumThreadUpdated
{
    public function __construct(
        public int $threadId,
        public int $channelId,
        public string $actorId,
    ) {}
}
