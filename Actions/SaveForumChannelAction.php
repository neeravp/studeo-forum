<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Events\ForumChannelSaved;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Services\ForumSlugRedirectService;
use Studeo\Forum\Support\Slugs;

final class SaveForumChannelAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumSlugRedirectService $slugRedirects,
    ) {}

    /**
     * Create or update a forum channel with SEO slug preservation.
     */
    public function __invoke(ForumChannelInput $data, string $actorId, ?ForumChannel $channel = null): ForumChannel
    {
        $this->authorize($actorId, $channel);

        return DB::transaction(function () use ($data, $actorId, $channel): ForumChannel {
            $isCreated = $channel === null;
            $target = $this->resolveChannelInstance($channel);
            $previousSlug = $isCreated ? null : $target->slug;
            $this->fillChannelAttributes($target, $data);
            $target->save();
            $this->slugRedirects->recordSlugChange(ForumSlugEntityType::Channel, $target->id, $previousSlug, $target->slug);
            $this->dispatchSavedEvent($target, $actorId, $isCreated);

            return $target;
        });
    }

    private function authorize(string $actorId, ?ForumChannel $channel): void
    {
        $ability = $channel === null ? ForumAbility::ChannelCreate : ForumAbility::ChannelUpdate;
        $context = new ForumAuthorizationContext($actorId, $ability, $channel?->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to save forum channels.');
        }
    }

    private function resolveChannelInstance(?ForumChannel $channel): ForumChannel
    {
        return $channel ?? new ForumChannel;
    }

    private function fillChannelAttributes(ForumChannel $channel, ForumChannelInput $data): void
    {
        $slug = $this->resolveChannelSlug($channel, $data);

        $channel->fill([
            'name' => $data->name,
            'slug' => $slug,
            'description' => $data->description,
            'order' => $data->order,
        ]);
    }

    private function resolveChannelSlug(ForumChannel $channel, ForumChannelInput $data): string
    {
        return Slugs::normalize($data->slug, $channel->slug, $data->name, 'channel');
    }

    private function dispatchSavedEvent(ForumChannel $channel, string $actorId, bool $isCreated): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumChannelSaved(
            channelId: $channel->id,
            slug: $channel->slug,
            actorId: $actorId,
            isCreated: $isCreated,
        )));
    }
}
