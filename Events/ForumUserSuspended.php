<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumUserSuspended
{
    public function __construct(
        public int $suspensionId,
        public string $userId,
        public string $actorId,
        public string $reason,
        public ?string $suspendedUntil,
    ) {}
}
