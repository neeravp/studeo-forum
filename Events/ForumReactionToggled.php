<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

use Studeo\Forum\Enums\ForumReactionType;

final readonly class ForumReactionToggled
{
    public function __construct(
        public string $userId,
        public string $reactableType,
        public int $reactableId,
        public ForumReactionType $type,
        public string $scope,
        public string $action,
    ) {}
}
