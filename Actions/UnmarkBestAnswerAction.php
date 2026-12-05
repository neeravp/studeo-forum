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
use Studeo\Forum\Events\BestAnswerUnmarked;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\InvalidBestAnswerException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumThread;

final class UnmarkBestAnswerAction
{
    public function __construct(
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Clear the accepted best answer for a thread and reverse its reputation bonus idempotently.
     */
    public function __invoke(ForumThread $thread, string $userId): ForumThread
    {
        $this->authorize($userId, $thread);

        return DB::transaction(function () use ($thread, $userId): ForumThread {
            $lockedThread = ForumThread::query()->whereKey($thread->id)->lockForUpdate()->first();

            if ($lockedThread === null) {
                throw ForumContentNotFoundException::thread();
            }

            return $this->processUnmark($lockedThread, $thread, $userId);
        });
    }

    private function processUnmark(ForumThread $lockedThread, ForumThread $originalThread, string $userId): ForumThread
    {
        $threadAuthorId = $this->guardUserIsThreadAuthor($lockedThread, $userId);
        $previousAnswerId = $lockedThread->best_answer_id;

        if ($previousAnswerId === null) {
            $originalThread->best_answer_id = null;

            return $lockedThread->load('bestAnswer');
        }

        $this->applyUnmarkTransition($lockedThread, $previousAnswerId, $threadAuthorId, $userId);
        $originalThread->best_answer_id = null;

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
            throw InvalidBestAnswerException::notThreadAuthorToUnmark();
        }

        return $post->author_id;
    }

    private function applyUnmarkTransition(
        ForumThread $thread,
        int $previousAnswerId,
        string $threadAuthorId,
        string $actorId,
    ): void {
        $this->revertBestAnswerReputation($previousAnswerId, $threadAuthorId);
        $this->clearThreadBestAnswer($thread);
        $this->dispatchUnmarkedEvent($thread->id, $previousAnswerId, $actorId);
    }

    private function revertBestAnswerReputation(int $answerId, string $threadAuthorId): void
    {
        $previous = ForumAnswer::query()->find($answerId);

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

    private function clearThreadBestAnswer(ForumThread $thread): void
    {
        $thread->best_answer_id = null;
        $thread->save();
    }

    private function dispatchUnmarkedEvent(int $threadId, int $previousAnswerId, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BestAnswerUnmarked(
            threadId: $threadId,
            previousAnswerId: $previousAnswerId,
            actorId: $actorId,
        )));
    }
}
