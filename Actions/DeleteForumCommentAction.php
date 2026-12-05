<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Events\ForumCommentDeleted;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Services\ForumContentCleanupService;
use Studeo\Forum\Services\ForumModerationTransitionService;

final class DeleteForumCommentAction
{
    public function __construct(
        private readonly ForumModerationTransitionService $transitions,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumContentCleanupService $cleanup,
    ) {}

    /**
     * Delete a comment and decrement the target's active comments counter when active.
     */
    public function __invoke(ForumComment $comment, string $actorId): bool
    {
        $this->authorize($actorId, $comment);

        return DB::transaction(fn (): bool => $this->performDeletion($comment, $actorId));
    }

    private function performDeletion(ForumComment $comment, string $actorId): bool
    {
        $commentId = $comment->id;
        $postId = $comment->post_id;
        $answerId = $comment->answer_id;
        $authorId = $comment->author_id;
        $wasActive = $comment->isActive();
        $deleted = (bool) $comment->delete();

        $this->finalizeDeletion($comment, $commentId, $postId, $answerId, $authorId, $actorId, $wasActive, $deleted);

        return $deleted;
    }

    private function finalizeDeletion(
        ForumComment $comment,
        int $commentId,
        int $postId,
        ?int $answerId,
        string $authorId,
        string $actorId,
        bool $wasActive,
        bool $deleted,
    ): void {
        if ($this->shouldDecrementTargetCount($deleted, $wasActive)) {
            $this->transitions->adjustCountersForStatusChange($comment, ForumPostStatus::Active, ForumPostStatus::Spam);
        }

        if ($deleted) {
            $this->cleanup->purgeComment($commentId);
        }

        $this->dispatchDeletedEvent($commentId, $postId, $answerId, $authorId, $actorId, $deleted);
    }

    private function shouldDecrementTargetCount(bool $deleted, bool $wasActive): bool
    {
        return $deleted && $wasActive;
    }

    private function authorize(string $actorId, ForumComment $comment): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::CommentDelete, $comment->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete forum comments.');
        }
    }

    private function dispatchDeletedEvent(
        int $commentId,
        int $postId,
        ?int $answerId,
        string $authorId,
        string $actorId,
        bool $deleted,
    ): void {
        if (! $deleted) {
            return;
        }

        DB::afterCommit(fn () => $this->events->dispatch(new ForumCommentDeleted(
            commentId: $commentId,
            postId: $postId,
            answerId: $answerId,
            authorId: $authorId,
            actorId: $actorId,
        )));
    }
}
