<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Events\ForumThreadCreated;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumImageAttachmentService;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Forum\Services\ForumProfanityFilterService;
use Studeo\Forum\Services\ForumSlugRedirectService;
use Studeo\Forum\Support\Slugs;

final class CreateForumThreadAction
{
    public function __construct(
        private readonly ForumProfanityFilterService $filter,
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumSlugRedirectService $slugRedirects,
        private readonly ForumParticipationGuard $participation,
        private readonly ForumImageAttachmentService $images,
    ) {}

    /**
     * Create a new forum discussion thread, sync tags, and award points.
     */
    public function __invoke(ForumThreadInput $data): ForumThread
    {
        $this->authorizeThreadCreation($data);

        return DB::transaction(function () use ($data): ForumThread {
            $this->participation->ensureNotSuspended($data->author_id);
            $this->guardChannelExists($data->channel_id);

            $status = $this->determineInitialStatus($data);
            $thread = $this->createThreadRecord($data);
            $post = $this->createRootPost($thread, $data, $status);
            $this->finalizeThreadCreation($thread, $post, $data, $status);

            return $thread->load(['channel', 'tags', 'post']);
        });
    }

    private function authorizeThreadCreation(ForumThreadInput $data): void
    {
        $this->authorizeAbility($data->author_id, ForumAbility::ThreadCreate, $data->channel_id, 'You are not authorized to create forum threads.');
        $this->authorizeOptionalFlag($data->is_pinned, $data->author_id, ForumAbility::ThreadPin, $data->channel_id, 'You are not authorized to pin forum threads.');
        $this->authorizeOptionalFlag($data->is_locked, $data->author_id, ForumAbility::ThreadLock, $data->channel_id, 'You are not authorized to lock forum threads.');
    }

    private function authorizeOptionalFlag(
        bool $requested,
        string $actorId,
        ForumAbility $ability,
        int $channelId,
        string $message,
    ): void {
        if ($requested) {
            $this->authorizeAbility($actorId, $ability, $channelId, $message);
        }
    }

    private function authorizeAbility(string $actorId, ForumAbility $ability, int $channelId, string $message): void
    {
        $context = new ForumAuthorizationContext(
            actorId: $actorId,
            ability: $ability,
            subject: $channelId,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException($message);
        }
    }

    private function guardChannelExists(int $channelId): void
    {
        if (! ForumChannel::query()->whereKey($channelId)->exists()) {
            throw ForumContentNotFoundException::channel();
        }
    }

    private function determineInitialStatus(ForumThreadInput $data): ForumPostStatus
    {
        $content = $data->title."\n".$data->body;

        return $this->requiresModeration($content)
            ? ForumPostStatus::PendingModeration
            : ForumPostStatus::Active;
    }

    private function requiresModeration(string $content): bool
    {
        return $this->filter->containsProfanity($content) || $this->filter->exceedsLinkLimit($content);
    }

    private function createThreadRecord(ForumThreadInput $data): ForumThread
    {
        $thread = ForumThread::create([
            'channel_id' => $data->channel_id,
            'title' => $data->title,
            'slug' => $this->resolveThreadSlug($data->slug, $data->title),
            'is_pinned' => $data->is_pinned,
            'is_locked' => $data->is_locked,
        ]);

        $this->slugRedirects->recordSlugChange(ForumSlugEntityType::Thread, $thread->id, null, $thread->slug);

        return $thread;
    }

    private function resolveThreadSlug(?string $explicitSlug, string $title): string
    {
        return Slugs::normalize($explicitSlug, null, $title, 'thread', appendRandomSuffix: true);
    }

    private function createRootPost(ForumThread $thread, ForumThreadInput $data, ForumPostStatus $status): ForumPost
    {
        return ForumPost::create([
            'thread_id' => $thread->id,
            'author_id' => $data->author_id,
            'body' => $data->body,
            'status' => $status,
            'approved_at' => $status === ForumPostStatus::Active ? now() : null,
        ]);
    }

    private function finalizeThreadCreation(
        ForumThread $thread,
        ForumPost $post,
        ForumThreadInput $data,
        ForumPostStatus $status,
    ): void {
        $this->images->syncForTarget('post', $post->id, $data->body, $data->author_id);
        $this->synchronizeTags($thread, $data->tags);
        $this->rewardAuthorIfActive($thread, $data->author_id, $status);
        $this->dispatchCreatedEvent($thread, $post, $status);
    }

    /**
     * @param  array<int, string>  $tags
     */
    private function synchronizeTags(ForumThread $thread, array $tags): void
    {
        if ($tags === []) {
            return;
        }

        $tagIds = array_filter(array_map($this->resolveTagId(...), $tags));

        $thread->tags()->sync($tagIds);
    }

    private function resolveTagId(string $tagName): ?int
    {
        return ForumTag::resolve($tagName)?->id;
    }

    private function rewardAuthorIfActive(ForumThread $thread, string $authorId, ForumPostStatus $status): void
    {
        if ($status !== ForumPostStatus::Active) {
            return;
        }

        $points = (int) config('forum.reputation.points.thread_created', 20);

        ($this->awardPoints)(ForumReputationPointInput::fromValidated([
            'user_id' => $authorId,
            'points' => $points,
            'action' => 'thread_created',
            'reference_type' => 'thread',
            'reference_id' => $thread->id,
        ]));
    }

    private function dispatchCreatedEvent(ForumThread $thread, ForumPost $post, ForumPostStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumThreadCreated(
            threadId: $thread->id,
            postId: $post->id,
            channelId: $thread->channel_id,
            authorId: $post->author_id,
            status: $status,
        )));
    }
}
