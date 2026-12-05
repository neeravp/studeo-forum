<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumThreadLocked;
use Studeo\Forum\Models\ForumThread;

final class LockForumThreadAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Lock or unlock a thread.
     */
    public function __invoke(ForumThread $thread, string $actorId, bool $lock = true): ForumThread
    {
        $this->authorize($actorId, $thread);

        if ($thread->is_locked === $lock) {
            return $thread;
        }

        return DB::transaction(function () use ($thread, $actorId, $lock): ForumThread {
            $thread->is_locked = $lock;
            $thread->save();
            $this->dispatchLockedEvent($thread, $actorId, $lock);

            return $thread;
        });
    }

    private function authorize(string $actorId, ForumThread $thread): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ThreadLock, $thread->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to lock forum threads.');
        }
    }

    private function dispatchLockedEvent(ForumThread $thread, string $actorId, bool $lock): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumThreadLocked(
            threadId: $thread->id,
            actorId: $actorId,
            isLocked: $lock,
        )));
    }
}
