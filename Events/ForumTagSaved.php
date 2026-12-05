<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumTagSaved
{
    public function __construct(
        public int $tagId,
        public string $slug,
        public string $actorId,
        public bool $isCreated,
    ) {}
}
