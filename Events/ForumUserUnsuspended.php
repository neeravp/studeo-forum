<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumUserUnsuspended
{
    public function __construct(
        public string $userId,
        public string $actorId,
    ) {}
}
