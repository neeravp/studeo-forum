<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

use Studeo\Forum\Enums\ForumFlagReason;

final readonly class ForumContentFlagged
{
    public function __construct(
        public int $flagId,
        public string $userId,
        public string $flaggableType,
        public int $flaggableId,
        public ForumFlagReason $reason,
        public bool $quarantined,
    ) {}
}
