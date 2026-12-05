<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumChannelEnabledToggled;
use Studeo\Forum\Models\ForumChannel;

final class ToggleForumChannelEnabledAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Enable or disable a forum channel.
     */
    public function __invoke(ForumChannel $channel, string $actorId, bool $enabled = true): ForumChannel
    {
        $this->authorize($actorId, $channel);

        if ($channel->is_enabled === $enabled) {
            return $channel;
        }

        return DB::transaction(function () use ($channel, $actorId, $enabled): ForumChannel {
            $channel->is_enabled = $enabled;
            $channel->save();
            $this->dispatchToggledEvent($channel, $actorId, $enabled);

            return $channel;
        });
    }

    private function authorize(string $actorId, ForumChannel $channel): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ChannelEnable, $channel->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to toggle forum channel availability.');
        }
    }

    private function dispatchToggledEvent(ForumChannel $channel, string $actorId, bool $enabled): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumChannelEnabledToggled(
            channelId: $channel->id,
            actorId: $actorId,
            isEnabled: $enabled,
        )));
    }
}
