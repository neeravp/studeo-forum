<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

use Studeo\Forum\Enums\ForumPostStatus;

final readonly class ForumThreadCreated
{
    public function __construct(
        public int $threadId,
        public int $postId,
        public int $channelId,
        public string $authorId,
        public ForumPostStatus $status,
    ) {}
}
