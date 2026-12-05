<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;

final class ForumModerationTransitionService
{
    public function adjustCountersForStatusChange(
        ForumPost|ForumAnswer|ForumComment $content,
        ForumPostStatus $previousStatus,
        ForumPostStatus $newStatus,
    ): void {
        $wasActive = $previousStatus === ForumPostStatus::Active;
        $isActive = $newStatus === ForumPostStatus::Active;

        if ($wasActive === $isActive) {
            return;
        }

        $this->applyCounterDelta($content, $isActive);
    }

    private function applyCounterDelta(ForumPost|ForumAnswer|ForumComment $content, bool $isActive): void
    {
        if ($content instanceof ForumAnswer) {
            $this->adjustThreadAnswerCount($content->thread_id, $isActive);

            return;
        }

        if ($content instanceof ForumComment) {
            $this->adjustCommentTargetCount($content, $isActive);
        }
    }

    public function decrementCounterForTarget(string $type, int $id): void
    {
        if ($type === 'answer') {
            $this->decrementAnswerThreadCount($id);

            return;
        }

        if ($type === 'comment') {
            $this->decrementCommentTargetCount($id);
        }
    }

    public function firstApprovalReputationInput(
        ForumPost|ForumAnswer|ForumComment $content,
        ForumPostStatus $previousStatus,
        ForumPostStatus $newStatus,
        bool $wasNeverApproved,
    ): ?ForumReputationPointInput {
        if (! $this->shouldAwardFirstApproval($previousStatus, $newStatus, $wasNeverApproved)) {
            return null;
        }

        return match (true) {
            $content instanceof ForumPost => $this->threadCreatedInput($content),
            $content instanceof ForumAnswer => $this->answerPostedInput($content),
            default => null,
        };
    }

    private function decrementAnswerThreadCount(int $answerId): void
    {
        $answer = ForumAnswer::query()->find($answerId);

        if ($answer !== null) {
            $this->adjustThreadAnswerCount($answer->thread_id, false);
        }
    }

    private function decrementCommentTargetCount(int $commentId): void
    {
        $comment = ForumComment::query()->find($commentId);

        if ($comment !== null) {
            $this->adjustCommentTargetCount($comment, false);
        }
    }

    private function adjustThreadAnswerCount(int $threadId, bool $increment): void
    {
        if ($increment) {
            ForumThread::query()->where('id', $threadId)->increment('answers_count');

            return;
        }

        ForumThread::query()
            ->where('id', $threadId)
            ->where('answers_count', '>', 0)
            ->decrement('answers_count');
    }

    private function adjustCommentTargetCount(ForumComment $comment, bool $increment): void
    {
        if ($comment->answer_id !== null) {
            $this->adjustAnswerCommentCount($comment->answer_id, $increment);

            return;
        }

        $this->adjustPostCommentCount($comment->post_id, $increment);
    }

    private function adjustAnswerCommentCount(int $answerId, bool $increment): void
    {
        if ($increment) {
            ForumAnswer::query()->where('id', $answerId)->increment('comments_count');

            return;
        }

        ForumAnswer::query()
            ->where('id', $answerId)
            ->where('comments_count', '>', 0)
            ->decrement('comments_count');
    }

    private function adjustPostCommentCount(int $postId, bool $increment): void
    {
        if ($increment) {
            ForumPost::query()->where('id', $postId)->increment('comments_count');

            return;
        }

        ForumPost::query()
            ->where('id', $postId)
            ->where('comments_count', '>', 0)
            ->decrement('comments_count');
    }

    private function shouldAwardFirstApproval(
        ForumPostStatus $previousStatus,
        ForumPostStatus $newStatus,
        bool $wasNeverApproved,
    ): bool {
        return $wasNeverApproved
            && $newStatus === ForumPostStatus::Active
            && $previousStatus !== ForumPostStatus::Active;
    }

    private function threadCreatedInput(ForumPost $post): ForumReputationPointInput
    {
        return ForumReputationPointInput::fromValidated([
            'user_id' => $post->author_id,
            'points' => (int) config('forum.reputation.points.thread_created', 20),
            'action' => 'thread_created',
            'reference_type' => 'thread',
            'reference_id' => $post->thread_id,
        ]);
    }

    private function answerPostedInput(ForumAnswer $answer): ForumReputationPointInput
    {
        return ForumReputationPointInput::fromValidated([
            'user_id' => $answer->author_id,
            'points' => (int) config('forum.reputation.points.answer_posted', 15),
            'action' => 'answer_posted',
            'reference_type' => 'answer',
            'reference_id' => $answer->id,
        ]);
    }
}
