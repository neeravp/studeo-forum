<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumThreadPinned;
use Studeo\Forum\Models\ForumThread;

final class PinForumThreadAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Pin or unpin a thread.
     */
    public function __invoke(ForumThread $thread, string $actorId, bool $pinned = true): ForumThread
    {
        $this->authorize($actorId, $thread);

        if ($thread->is_pinned === $pinned) {
            return $thread;
        }

        return DB::transaction(function () use ($thread, $actorId, $pinned): ForumThread {
            $thread->is_pinned = $pinned;
            $thread->save();
            $this->dispatchPinnedEvent($thread, $actorId, $pinned);

            return $thread;
        });
    }

    private function authorize(string $actorId, ForumThread $thread): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ThreadPin, $thread->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to pin forum threads.');
        }
    }

    private function dispatchPinnedEvent(ForumThread $thread, string $actorId, bool $pinned): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumThreadPinned(
            threadId: $thread->id,
            actorId: $actorId,
            isPinned: $pinned,
        )));
    }
}
