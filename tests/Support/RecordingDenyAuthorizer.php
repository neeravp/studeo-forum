<?php

declare(strict_types=1);

namespace Studeo\Forum\Tests\Support;

use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;

final class RecordingDenyAuthorizer implements ForumAuthorizer
{
    /**
     * @var list<ForumAuthorizationContext>
     */
    public array $contexts = [];

    public function allows(ForumAuthorizationContext $context): bool
    {
        $this->contexts[] = $context;

        return false;
    }
}
