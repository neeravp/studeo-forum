<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Events\ForumThreadUpdated;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumImageAttachmentService;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Forum\Services\ForumProfanityFilterService;
use Studeo\Forum\Services\ForumSlugRedirectService;
use Studeo\Forum\Support\Slugs;

final class UpdateForumThreadAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumSlugRedirectService $slugRedirects,
        private readonly ForumProfanityFilterService $filter,
        private readonly ForumParticipationGuard $participation,
        private readonly ForumImageAttachmentService $images,
    ) {}

    /**
     * Update thread metadata, root content, and synchronize tags while preserving authorship and lock/pin state.
     */
    public function __invoke(ForumThread $thread, ForumThreadInput $data, string $actorId): ForumThread
    {
        $this->authorize($actorId, $thread);

        return DB::transaction(function () use ($thread, $data, $actorId): ForumThread {
            $this->guardCanUpdate($thread, $data->channel_id, $actorId);
            $this->applyThreadUpdate($thread, $data, $actorId);

            return $thread->load(['channel', 'tags', 'post']);
        });
    }

    private function authorize(string $actorId, ForumThread $thread): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ThreadUpdate, $thread->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update forum threads.');
        }
    }

    private function guardCanUpdate(ForumThread $thread, int $channelId, string $actorId): void
    {
        $this->participation->ensureNotSuspended($actorId);

        if ($thread->is_locked) {
            throw ThreadLockedException::forThreads();
        }

        if (! ForumChannel::query()->whereKey($channelId)->exists()) {
            throw ForumContentNotFoundException::channel();
        }
    }

    private function applyThreadUpdate(ForumThread $thread, ForumThreadInput $data, string $actorId): void
    {
        $previousSlug = $thread->slug;
        $this->fillThreadAttributes($thread, $data);
        $thread->save();
        $this->slugRedirects->recordSlugChange(ForumSlugEntityType::Thread, $thread->id, $previousSlug, $thread->slug);
        $this->updateRootPost($thread, $data, $actorId);
        $this->synchronizeTags($thread, $data->tags);
        $this->dispatchUpdatedEvent($thread, $actorId);
    }

    private function fillThreadAttributes(ForumThread $thread, ForumThreadInput $data): void
    {
        $thread->fill([
            'channel_id' => $data->channel_id,
            'title' => $data->title,
            'slug' => Slugs::normalize($data->slug, $thread->slug, $data->title, 'thread', appendRandomSuffix: true),
        ]);
    }

    private function updateRootPost(ForumThread $thread, ForumThreadInput $data, string $actorId): void
    {
        $post = $thread->post()->first();

        if ($post === null) {
            throw ForumContentNotFoundException::post();
        }

        $status = $this->resolveUpdatedStatus($post->status, $data->title."\n".$data->body);

        $post->update([
            'body' => $data->body,
            'status' => $status,
        ]);

        $this->images->syncForTarget('post', $post->id, $data->body, $actorId);
    }

    private function resolveUpdatedStatus(ForumPostStatus $currentStatus, string $content): ForumPostStatus
    {
        if ($this->requiresModeration($content)) {
            return ForumPostStatus::PendingModeration;
        }

        return $currentStatus;
    }

    private function requiresModeration(string $content): bool
    {
        return $this->filter->containsProfanity($content) || $this->filter->exceedsLinkLimit($content);
    }

    /**
     * @param  array<int, string>  $tags
     */
    private function synchronizeTags(ForumThread $thread, array $tags): void
    {
        $tagIds = array_filter(array_map($this->resolveTagId(...), $tags));

        $thread->tags()->sync($tagIds);
    }

    private function resolveTagId(string $tagName): ?int
    {
        return ForumTag::resolve($tagName)?->id;
    }

    private function dispatchUpdatedEvent(ForumThread $thread, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumThreadUpdated(
            threadId: $thread->id,
            channelId: $thread->channel_id,
            actorId: $actorId,
        )));
    }
}
