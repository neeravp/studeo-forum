<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumUserSuspended;
use Studeo\Forum\Models\ForumUserSuspension;

final class SuspendForumUserAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Suspend a user from forum participation (temporary or permanent).
     */
    public function __invoke(string $userId, string $reason, string $actorId, Carbon|string|null $until = null): ForumUserSuspension
    {
        $this->authorize($actorId, $userId);

        return DB::transaction(function () use ($userId, $reason, $actorId, $until): ForumUserSuspension {
            $expiry = $this->resolveSuspensionExpiry($until);
            $suspension = $this->persistSuspension($userId, $reason, $expiry);
            $this->dispatchSuspendedEvent($suspension, $actorId);

            return $suspension;
        });
    }

    private function authorize(string $actorId, string $userId): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::UserSuspend, $userId);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to suspend forum users.');
        }
    }

    private function resolveSuspensionExpiry(Carbon|string|null $until): ?Carbon
    {
        if ($until === null) {
            return null;
        }

        return $until instanceof Carbon ? $until : Carbon::parse($until);
    }

    private function persistSuspension(string $userId, string $reason, ?Carbon $until): ForumUserSuspension
    {
        return ForumUserSuspension::updateOrCreate(
            ['user_id' => $userId],
            [
                'reason' => $reason,
                'suspended_until' => $until,
            ]
        );
    }

    private function dispatchSuspendedEvent(ForumUserSuspension $suspension, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumUserSuspended(
            suspensionId: $suspension->id,
            userId: $suspension->user_id,
            actorId: $actorId,
            reason: $suspension->reason,
            suspendedUntil: $suspension->suspended_until?->toIso8601String(),
        )));
    }
}
