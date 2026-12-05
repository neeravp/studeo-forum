<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Services\ForumGuestAccessService;
use Symfony\Component\HttpFoundation\Response;

final class EnsureForumActorAuthenticated
{
    public function __construct(
        private readonly ForumActorResolver $actors,
        private readonly ForumGuestAccessService $guestAccess,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->guestAccess->canInteract($this->actors->resolveActorId())) {
            return new JsonResponse(['message' => 'Authentication is required for this forum action.'], 401);
        }

        return $next($request);
    }
}
