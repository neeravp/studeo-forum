<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumThreadEnabledToggled;
use Studeo\Forum\Models\ForumThread;

final class ToggleForumThreadEnabledAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Enable or disable a forum thread.
     */
    public function __invoke(ForumThread $thread, string $actorId, bool $enabled = true): ForumThread
    {
        $this->authorize($actorId, $thread);

        if ($thread->is_enabled === $enabled) {
            return $thread;
        }

        return DB::transaction(function () use ($thread, $actorId, $enabled): ForumThread {
            $thread->is_enabled = $enabled;
            $thread->save();
            $this->dispatchToggledEvent($thread, $actorId, $enabled);

            return $thread;
        });
    }

    private function authorize(string $actorId, ForumThread $thread): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ThreadEnable, $thread->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to toggle forum thread availability.');
        }
    }

    private function dispatchToggledEvent(ForumThread $thread, string $actorId, bool $enabled): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumThreadEnabledToggled(
            threadId: $thread->id,
            actorId: $actorId,
            isEnabled: $enabled,
        )));
    }
}
