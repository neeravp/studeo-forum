<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumThreadEnabledToggled
{
    public function __construct(
        public int $threadId,
        public string $actorId,
        public bool $isEnabled,
    ) {}
}
