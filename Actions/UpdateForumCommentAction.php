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
use Studeo\Forum\Events\ForumCommentUpdated;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Services\ForumModerationTransitionService;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Forum\Services\ForumProfanityFilterService;

final class UpdateForumCommentAction
{
    public function __construct(
        private readonly ForumProfanityFilterService $filter,
        private readonly ForumModerationTransitionService $transitions,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumParticipationGuard $participation,
    ) {}

    /**
     * Update a comment body while preserving authorship/target and re-filtering active edits.
     */
    public function __invoke(ForumComment $comment, string $body, string $actorId): ForumComment
    {
        $this->authorize($actorId, $comment);

        return DB::transaction(function () use ($comment, $body, $actorId): ForumComment {
            $this->participation->ensureNotSuspended($actorId);
            $this->guardThreadIsOpen($comment->post_id);

            $previousStatus = $comment->status;
            $newStatus = $this->resolveUpdatedStatus($previousStatus, $body);
            $this->persistCommentUpdate($comment, $body, $newStatus);
            $this->transitions->adjustCountersForStatusChange($comment, $previousStatus, $newStatus);
            $this->dispatchUpdatedEvent($comment, $actorId, $newStatus);

            return $comment;
        });
    }

    private function authorize(string $actorId, ForumComment $comment): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::CommentUpdate, $comment->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update forum comments.');
        }
    }

    private function guardThreadIsOpen(int $postId): void
    {
        $post = ForumPost::query()->with('thread')->find($postId);

        if ($post === null) {
            throw ForumContentNotFoundException::post();
        }

        if ($post->thread->is_locked) {
            throw ThreadLockedException::forComments();
        }
    }

    private function resolveUpdatedStatus(ForumPostStatus $currentStatus, string $body): ForumPostStatus
    {
        if ($this->requiresModeration($body)) {
            return ForumPostStatus::PendingModeration;
        }

        return $currentStatus;
    }

    private function requiresModeration(string $body): bool
    {
        return $this->filter->containsProfanity($body) || $this->filter->exceedsLinkLimit($body);
    }

    private function persistCommentUpdate(ForumComment $comment, string $body, ForumPostStatus $status): void
    {
        $comment->body = $body;
        $comment->status = $status;
        $comment->save();
    }

    private function dispatchUpdatedEvent(ForumComment $comment, string $actorId, ForumPostStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumCommentUpdated(
            commentId: $comment->id,
            postId: $comment->post_id,
            answerId: $comment->answer_id,
            actorId: $actorId,
            status: $status,
        )));
    }
}
