<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

use Studeo\Forum\Enums\ForumPostStatus;

final readonly class ForumAnswerUpdated
{
    public function __construct(
        public int $answerId,
        public int $threadId,
        public string $actorId,
        public ForumPostStatus $status,
    ) {}
}
