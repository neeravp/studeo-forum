<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumUserUnsuspended;
use Studeo\Forum\Models\ForumUserSuspension;

final class UnsuspendForumUserAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Lift active suspensions for a forum user idempotently.
     */
    public function __invoke(string $userId, string $actorId): bool
    {
        $this->authorize($actorId, $userId);

        return DB::transaction(function () use ($userId, $actorId): bool {
            $removed = ForumUserSuspension::query()
                ->where('user_id', $userId)
                ->active()
                ->delete();

            if ($removed === 0) {
                return false;
            }

            $this->dispatchUnsuspendedEvent($userId, $actorId);

            return true;
        });
    }

    private function authorize(string $actorId, string $userId): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::UserSuspend, $userId);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to lift forum user suspensions.');
        }
    }

    private function dispatchUnsuspendedEvent(string $userId, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumUserUnsuspended(
            userId: $userId,
            actorId: $actorId,
        )));
    }
}
