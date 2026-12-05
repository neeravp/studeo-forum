<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Events\ForumThreadDeleted;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumContentCleanupService;
use Studeo\Forum\Services\ForumSlugRedirectService;

final class DeleteForumThreadAction
{
    public function __construct(
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumSlugRedirectService $slugRedirects,
        private readonly ForumContentCleanupService $cleanup,
    ) {}

    /**
     * Delete a thread, cascade relations, and rollback creation reputation points.
     */
    public function __invoke(ForumThread $thread, string $actorId): bool
    {
        $this->authorize($actorId, $thread);

        return DB::transaction(fn (): bool => $this->performDeletion($thread, $actorId));
    }

    private function performDeletion(ForumThread $thread, string $actorId): bool
    {
        $threadId = $thread->id;
        $channelId = $thread->channel_id;
        $authorId = $this->resolveRootPostAuthorId($thread);
        $targets = $this->cleanup->snapshotForThread($thread);

        $this->revertAuthorThreadPoints($threadId, $authorId);
        $deleted = (bool) $thread->delete();
        $this->finalizeDeletion($threadId, $channelId, $authorId, $actorId, $targets, $deleted);

        return $deleted;
    }

    /**
     * @param  array{posts: list<int>, answers: list<int>, comments: list<int>}  $targets
     */
    private function finalizeDeletion(
        int $threadId,
        int $channelId,
        string $authorId,
        string $actorId,
        array $targets,
        bool $deleted,
    ): void {
        if (! $deleted) {
            return;
        }

        $this->cleanup->purgeTargets($targets);
        $this->slugRedirects->forgetForEntity(ForumSlugEntityType::Thread, $threadId);
        $this->dispatchDeletedEvent($threadId, $channelId, $authorId, $actorId);
    }

    private function authorize(string $actorId, ForumThread $thread): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ThreadDelete, $thread->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete forum threads.');
        }
    }

    private function resolveRootPostAuthorId(ForumThread $thread): string
    {
        $post = $thread->post()->first();

        if ($post === null) {
            throw ForumContentNotFoundException::post();
        }

        return $post->author_id;
    }

    private function revertAuthorThreadPoints(int $threadId, string $authorId): void
    {
        $awarded = ForumReputationLedger::query()
            ->where('user_id', $authorId)
            ->where('action', 'thread_created')
            ->where('reference_type', 'thread')
            ->where('reference_id', $threadId)
            ->orderByDesc('id')
            ->first();

        if ($this->hasNoAwardedPoints($awarded)) {
            return;
        }

        ($this->awardPoints)(ForumReputationPointInput::fromValidated([
            'user_id' => $authorId,
            'points' => -$awarded->points,
            'action' => 'thread_deleted',
            'reference_type' => 'thread',
            'reference_id' => $threadId,
            'is_reversal' => true,
        ]));
    }

    /**
     * @phpstan-assert-if-false ForumReputationLedger $awarded
     */
    private function hasNoAwardedPoints(?ForumReputationLedger $awarded): bool
    {
        return $awarded === null || $awarded->points <= 0;
    }

    private function dispatchDeletedEvent(
        int $threadId,
        int $channelId,
        string $authorId,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumThreadDeleted(
            threadId: $threadId,
            channelId: $channelId,
            authorId: $authorId,
            actorId: $actorId,
        )));
    }
}
