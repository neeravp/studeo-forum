<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Events\ForumChannelDeleted;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Services\ForumContentCleanupService;
use Studeo\Forum\Services\ForumSlugRedirectService;

final class DeleteForumChannelAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumSlugRedirectService $slugRedirects,
        private readonly ForumContentCleanupService $cleanup,
    ) {}

    /**
     * Delete a forum channel and cascade its owned discussions.
     */
    public function __invoke(ForumChannel $channel, string $actorId): bool
    {
        $this->authorize($actorId, $channel);

        return DB::transaction(function () use ($channel, $actorId): bool {
            $channelId = $channel->id;
            $slug = $channel->slug;
            $threadIds = $this->channelThreadIds($channel);
            $targets = $this->cleanup->snapshotForChannel($channel);
            $deleted = (bool) $channel->delete();
            $this->finalizeDeletion($channelId, $slug, $actorId, $threadIds, $targets, $deleted);

            return $deleted;
        });
    }

    /**
     * @param  list<int>  $threadIds
     * @param  array{posts: list<int>, answers: list<int>, comments: list<int>}  $targets
     */
    private function finalizeDeletion(
        int $channelId,
        string $slug,
        string $actorId,
        array $threadIds,
        array $targets,
        bool $deleted,
    ): void {
        if (! $deleted) {
            return;
        }

        $this->cleanup->purgeTargets($targets);
        $this->slugRedirects->forgetForEntity(ForumSlugEntityType::Channel, $channelId);
        $this->slugRedirects->forgetForEntities(ForumSlugEntityType::Thread, $threadIds);
        $this->dispatchDeletedEvent($channelId, $slug, $actorId);
    }

    private function authorize(string $actorId, ForumChannel $channel): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ChannelDelete, $channel->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete forum channels.');
        }
    }

    /**
     * @return list<int>
     */
    private function channelThreadIds(ForumChannel $channel): array
    {
        return array_values(array_map('intval', $channel->threads()->pluck('id')->all()));
    }

    private function dispatchDeletedEvent(int $channelId, string $slug, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumChannelDeleted(
            channelId: $channelId,
            slug: $slug,
            actorId: $actorId,
        )));
    }
}
