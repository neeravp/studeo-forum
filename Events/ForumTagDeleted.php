<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumTagDeleted
{
    public function __construct(
        public int $tagId,
        public string $slug,
        public string $actorId,
    ) {}
}
