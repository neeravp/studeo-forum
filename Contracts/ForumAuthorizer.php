<?php

declare(strict_types=1);

namespace Studeo\Forum\Contracts;

interface ForumAuthorizer
{
    public function allows(ForumAuthorizationContext $context): bool;
}
