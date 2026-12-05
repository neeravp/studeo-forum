<?php

declare(strict_types=1);

namespace Studeo\Forum\Support;

use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;

final class DenyAllForumAuthorizer implements ForumAuthorizer
{
    public function allows(ForumAuthorizationContext $context): bool
    {
        return false;
    }
}
