<?php

declare(strict_types=1);

namespace Studeo\Forum\Http;

use Illuminate\Contracts\Container\Container;
use Studeo\Forum\Contracts\ForumActorResolver;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ActorContext
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function optionalId(): ?string
    {
        /** @var ForumActorResolver $actors */
        $actors = $this->container->make(ForumActorResolver::class);
        $actorId = $actors->resolveActorId();

        if ($actorId === null) {
            return null;
        }

        $trimmed = trim($actorId);

        return $trimmed === '' ? null : $trimmed;
    }

    public function requireId(): string
    {
        return $this->optionalId() ?? throw new HttpException(401, 'Authentication is required for this forum action.');
    }
}
