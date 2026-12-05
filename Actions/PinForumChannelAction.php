<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumChannelPinned;
use Studeo\Forum\Models\ForumChannel;

final class PinForumChannelAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Pin or unpin a forum channel.
     */
    public function __invoke(ForumChannel $channel, string $actorId, bool $pinned = true): ForumChannel
    {
        $this->authorize($actorId, $channel);

        if ($channel->is_pinned === $pinned) {
            return $channel;
        }

        return DB::transaction(function () use ($channel, $actorId, $pinned): ForumChannel {
            $channel->is_pinned = $pinned;
            $channel->save();
            $this->dispatchPinnedEvent($channel, $actorId, $pinned);

            return $channel;
        });
    }

    private function authorize(string $actorId, ForumChannel $channel): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ChannelPin, $channel->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to pin forum channels.');
        }
    }

    private function dispatchPinnedEvent(ForumChannel $channel, string $actorId, bool $pinned): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumChannelPinned(
            channelId: $channel->id,
            actorId: $actorId,
            isPinned: $pinned,
        )));
    }
}
