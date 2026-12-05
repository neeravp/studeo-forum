<?php

declare(strict_types=1);

namespace Studeo\Forum\Contracts;

use Studeo\Forum\Enums\ForumAbility;

final readonly class ForumAuthorizationContext
{
    public function __construct(
        public string $actorId,
        public ForumAbility $ability,
        public mixed $subject = null,
    ) {}
}
