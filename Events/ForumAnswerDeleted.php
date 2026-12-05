<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumAnswerDeleted
{
    public function __construct(
        public int $answerId,
        public int $threadId,
        public string $authorId,
        public string $actorId,
    ) {}
}
