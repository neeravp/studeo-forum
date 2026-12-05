<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

use Studeo\Forum\Enums\ForumPostStatus;

final readonly class ForumAnswerCreated
{
    public function __construct(
        public int $answerId,
        public int $threadId,
        public string $authorId,
        public ForumPostStatus $status,
    ) {}
}
