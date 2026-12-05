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
use Studeo\Forum\Events\BestAnswerMarked;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\InvalidBestAnswerException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumThread;

final class MarkBestAnswerAction
{
    public function __construct(
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Mark an active answer as the best answer for a thread and award reputation bonus.
     */
    public function __invoke(ForumThread $thread, ForumAnswer $answer, string $userId): ForumThread
    {
        $this->authorize($userId, $thread);

        return DB::transaction(function () use ($thread, $answer, $userId): ForumThread {
            $lockedThread = ForumThread::query()->whereKey($thread->id)->lockForUpdate()->first();

            if ($lockedThread === null) {
                throw ForumContentNotFoundException::thread();
            }

            return $this->processBestAnswerMarking($lockedThread, $thread, $answer, $userId);
        });
    }

    private function processBestAnswerMarking(
        ForumThread $lockedThread,
        ForumThread $originalThread,
        ForumAnswer $answer,
        string $userId,
    ): ForumThread {
        $threadAuthorId = $this->guardUserIsThreadAuthor($lockedThread, $userId);
        $this->guardAnswerIsEligible($answer, $lockedThread);

        if ($lockedThread->best_answer_id === $answer->id) {
            $originalThread->best_answer_id = $lockedThread->best_answer_id;

            return $lockedThread->load('bestAnswer');
        }

        $previousAnswerId = $lockedThread->best_answer_id;
        $this->applyBestAnswerTransition($lockedThread, $answer, $threadAuthorId, $previousAnswerId, $userId);
        $originalThread->best_answer_id = $lockedThread->best_answer_id;

        return $lockedThread->load('bestAnswer');
    }

    private function authorize(string $actorId, ForumThread $thread): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::ThreadUpdate, $thread->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update thread answers.');
        }
    }

    private function guardUserIsThreadAuthor(ForumThread $thread, string $userId): string
    {
        $post = $thread->post()->first();

        if ($post === null) {
            throw ForumContentNotFoundException::post();
        }

        if ($post->author_id !== $userId) {
            throw InvalidBestAnswerException::notThreadAuthor();
        }

        return $post->author_id;
    }

    private function guardAnswerIsEligible(ForumAnswer $answer, ForumThread $thread): void
    {
        if ($answer->thread_id !== $thread->id) {
            throw InvalidBestAnswerException::answerDoesNotBelongToThread();
        }

        if (! $answer->isActive()) {
            throw InvalidBestAnswerException::answerNotActive();
        }
    }

    private function applyBestAnswerTransition(
        ForumThread $thread,
        ForumAnswer $answer,
        string $threadAuthorId,
        ?int $previousAnswerId,
        string $actorId,
    ): void {
        $this->revertPreviousBestAnswerIfAny($thread, $threadAuthorId);
        $this->setNewBestAnswer($thread, $answer);
        $this->rewardBestAnswerAuthor($answer, $threadAuthorId);
        $this->dispatchMarkedEvent($thread->id, $answer->id, $previousAnswerId, $actorId);
    }

    private function revertPreviousBestAnswerIfAny(ForumThread $thread, string $threadAuthorId): void
    {
        if ($thread->best_answer_id === null) {
            return;
        }

        $previous = ForumAnswer::find($thread->best_answer_id);

        if ($this->shouldSkipReputationFor($previous, $threadAuthorId)) {
            return;
        }

        $points = (int) config('forum.reputation.points.best_answer_marked', 25);
        ($this->awardPoints)(ForumReputationPointInput::fromValidated([
            'user_id' => $previous->author_id,
            'actor_id' => $threadAuthorId,
            'points' => -$points,
            'action' => 'best_answer_unmarked',
            'reference_type' => 'answer',
            'reference_id' => $previous->id,
            'is_reversal' => true,
        ]));
    }

    /**
     * @phpstan-assert-if-false ForumAnswer $answer
     */
    private function shouldSkipReputationFor(?ForumAnswer $answer, string $threadAuthorId): bool
    {
        return $answer === null || $answer->author_id === $threadAuthorId;
    }

    private function setNewBestAnswer(ForumThread $thread, ForumAnswer $answer): void
    {
        $thread->best_answer_id = $answer->id;
        $thread->save();
    }

    private function rewardBestAnswerAuthor(ForumAnswer $answer, string $threadAuthorId): void
    {
        if ($answer->author_id === $threadAuthorId) {
            return;
        }

        $points = (int) config('forum.reputation.points.best_answer_marked', 25);

        ($this->awardPoints)(ForumReputationPointInput::fromValidated([
            'user_id' => $answer->author_id,
            'actor_id' => $threadAuthorId,
            'points' => $points,
            'action' => 'best_answer_marked',
            'reference_type' => 'answer',
            'reference_id' => $answer->id,
        ]));
    }

    private function dispatchMarkedEvent(int $threadId, int $answerId, ?int $previousAnswerId, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BestAnswerMarked(
            threadId: $threadId,
            answerId: $answerId,
            previousAnswerId: $previousAnswerId,
            actorId: $actorId,
        )));
    }
}
