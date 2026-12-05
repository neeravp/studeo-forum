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
use Studeo\Forum\Events\ForumAnswerDeleted;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumContentCleanupService;

final class DeleteForumAnswerAction
{
    public function __construct(
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumContentCleanupService $cleanup,
    ) {}

    /**
     * Delete an answer, adjust counts, clear best-answer state if set, and reverse awarded reputation.
     */
    public function __invoke(ForumAnswer $answer, string $actorId): bool
    {
        $this->authorize($actorId, $answer);

        return DB::transaction(fn (): bool => $this->performDeletion($answer, $actorId));
    }

    private function performDeletion(ForumAnswer $answer, string $actorId): bool
    {
        $answerId = $answer->id;
        $threadId = $answer->thread_id;
        $authorId = $answer->author_id;
        $targets = $this->cleanup->snapshotForAnswer($answer);

        $this->cleanupBeforeDelete($threadId, $answerId, $authorId, $answer->isActive());
        $deleted = (bool) $answer->delete();
        $this->finalizeDeletion($answerId, $threadId, $authorId, $actorId, $targets, $deleted);

        return $deleted;
    }

    /**
     * @param  array{posts: list<int>, answers: list<int>, comments: list<int>}  $targets
     */
    private function finalizeDeletion(
        int $answerId,
        int $threadId,
        string $authorId,
        string $actorId,
        array $targets,
        bool $deleted,
    ): void {
        if (! $deleted) {
            return;
        }

        $this->cleanup->purgeTargets($targets);
        $this->dispatchDeletedEvent($answerId, $threadId, $authorId, $actorId);
    }

    private function cleanupBeforeDelete(int $threadId, int $answerId, string $authorId, bool $wasActive): void
    {
        $this->clearBestAnswerAndThreadCount($threadId, $answerId, $authorId, $wasActive);
        $this->revertAwardedAnswerPoints($answerId, $authorId);
    }

    private function authorize(string $actorId, ForumAnswer $answer): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::AnswerDelete, $answer->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete forum answers.');
        }
    }

    private function clearBestAnswerAndThreadCount(
        int $threadId,
        int $answerId,
        string $answerAuthorId,
        bool $wasActive,
    ): void {
        $thread = ForumThread::query()->whereKey($threadId)->lockForUpdate()->first();

        if ($thread === null) {
            return;
        }

        $this->clearBestAnswerIfSelected($thread, $answerId, $answerAuthorId);
        $this->decrementActiveAnswersCount($threadId, $wasActive);
    }

    private function clearBestAnswerIfSelected(ForumThread $thread, int $answerId, string $answerAuthorId): void
    {
        if ($thread->best_answer_id !== $answerId) {
            return;
        }

        $this->revertBestAnswerPoints($thread, $answerId, $answerAuthorId);
        $thread->best_answer_id = null;
        $thread->save();
    }

    private function decrementActiveAnswersCount(int $threadId, bool $wasActive): void
    {
        if (! $wasActive) {
            return;
        }

        ForumThread::query()->where('id', $threadId)->where('answers_count', '>', 0)->decrement('answers_count');
    }

    private function revertBestAnswerPoints(ForumThread $thread, int $answerId, string $answerAuthorId): void
    {
        $threadAuthorId = $thread->post()->value('author_id');

        if ($this->shouldSkipBestAnswerReputation($threadAuthorId, $answerAuthorId)) {
            return;
        }

        $points = (int) config('forum.reputation.points.best_answer_marked', 25);

        ($this->awardPoints)(ForumReputationPointInput::fromValidated([
            'user_id' => $answerAuthorId,
            'actor_id' => $threadAuthorId,
            'points' => -$points,
            'action' => 'best_answer_unmarked',
            'reference_type' => 'answer',
            'reference_id' => $answerId,
            'is_reversal' => true,
        ]));
    }

    private function shouldSkipBestAnswerReputation(mixed $threadAuthorId, string $answerAuthorId): bool
    {
        return ! is_string($threadAuthorId) || $threadAuthorId === $answerAuthorId;
    }

    private function revertAwardedAnswerPoints(int $answerId, string $authorId): void
    {
        $awarded = ForumReputationLedger::query()
            ->where('user_id', $authorId)
            ->where('action', 'answer_posted')
            ->where('reference_type', 'answer')
            ->where('reference_id', $answerId)
            ->orderByDesc('id')
            ->first();

        if ($this->hasNoAwardedPoints($awarded)) {
            return;
        }

        ($this->awardPoints)(ForumReputationPointInput::fromValidated([
            'user_id' => $authorId,
            'points' => -$awarded->points,
            'action' => 'answer_deleted',
            'reference_type' => 'answer',
            'reference_id' => $answerId,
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
        int $answerId,
        int $threadId,
        string $authorId,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumAnswerDeleted(
            answerId: $answerId,
            threadId: $threadId,
            authorId: $authorId,
            actorId: $actorId,
        )));
    }
}
