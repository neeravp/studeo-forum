<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumThreadDeleted
{
    public function __construct(
        public int $threadId,
        public int $channelId,
        public string $authorId,
        public string $actorId,
    ) {}
}
