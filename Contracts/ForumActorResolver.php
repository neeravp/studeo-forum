<?php

declare(strict_types=1);

namespace Studeo\Forum\Contracts;

interface ForumActorResolver
{
    /**
     * Resolve the current authenticated actor scalar ID for HTTP requests, or null for guests.
     */
    public function resolveActorId(): ?string;
}
