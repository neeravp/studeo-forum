<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumCommentDeleted
{
    public function __construct(
        public int $commentId,
        public int $postId,
        public ?int $answerId,
        public string $authorId,
        public string $actorId,
    ) {}
}
