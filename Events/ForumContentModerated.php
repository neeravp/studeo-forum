<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

use Studeo\Forum\Enums\ForumPostStatus;

final readonly class ForumContentModerated
{
    public function __construct(
        public string $contentType,
        public int $contentId,
        public int $threadId,
        public string $actorId,
        public ForumPostStatus $previousStatus,
        public ForumPostStatus $status,
    ) {}
}
