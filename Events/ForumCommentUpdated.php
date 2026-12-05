<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

use Studeo\Forum\Enums\ForumPostStatus;

final readonly class ForumCommentUpdated
{
    public function __construct(
        public int $commentId,
        public int $postId,
        public ?int $answerId,
        public string $actorId,
        public ForumPostStatus $status,
    ) {}
}
