<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Events\ForumAnswerCreated;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumImageAttachmentService;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Forum\Services\ForumProfanityFilterService;

final class CreateForumAnswerAction
{
    public function __construct(
        private readonly ForumProfanityFilterService $filter,
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumParticipationGuard $participation,
        private readonly ForumImageAttachmentService $images,
    ) {}

    public function __invoke(ForumAnswerInput $data): ForumAnswer
    {
        $this->authorizeAnswerCreation($data);

        return DB::transaction(function () use ($data): ForumAnswer {
            $this->participation->ensureNotSuspended($data->author_id);
            $this->guardThreadIsOpen($data->thread_id);

            $status = $this->determineInitialStatus($data->body);
            $answer = $this->createAnswerRecord($data, $status);
            $this->finalizeAnswerCreation($answer, $status);

            return $answer;
        });
    }

    private function authorizeAnswerCreation(ForumAnswerInput $data): void
    {
        $context = new ForumAuthorizationContext(
            actorId: $data->author_id,
            ability: ForumAbility::AnswerCreate,
            subject: $data->thread_id,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create forum answers.');
        }
    }

    private function guardThreadIsOpen(int $threadId): void
    {
        $thread = ForumThread::query()->find($threadId);

        if (! $thread) {
            throw ForumContentNotFoundException::thread();
        }

        if ($thread->is_locked) {
            throw ThreadLockedException::forAnswers();
        }
    }

    private function determineInitialStatus(string $body): ForumPostStatus
    {
        return $this->requiresModeration($body)
            ? ForumPostStatus::PendingModeration
            : ForumPostStatus::Active;
    }

    private function requiresModeration(string $body): bool
    {
        return $this->filter->containsProfanity($body) || $this->filter->exceedsLinkLimit($body);
    }

    private function createAnswerRecord(ForumAnswerInput $data, ForumPostStatus $status): ForumAnswer
    {
        return ForumAnswer::create([
            'thread_id' => $data->thread_id,
            'author_id' => $data->author_id,
            'body' => $data->body,
            'status' => $status,
            'approved_at' => $status === ForumPostStatus::Active ? now() : null,
        ]);
    }

    private function finalizeAnswerCreation(ForumAnswer $answer, ForumPostStatus $status): void
    {
        $this->images->syncForTarget('answer', $answer->id, $answer->body, $answer->author_id);
        $this->applyActiveAnswerEffects($answer, $status);
        $this->dispatchCreatedEvent($answer, $status);
    }

    private function applyActiveAnswerEffects(ForumAnswer $answer, ForumPostStatus $status): void
    {
        if ($status !== ForumPostStatus::Active) {
            return;
        }

        ForumThread::query()->where('id', $answer->thread_id)->increment('answers_count');
        $this->rewardAuthorForAnswerCreation($answer);
    }

    private function rewardAuthorForAnswerCreation(ForumAnswer $answer): void
    {
        $points = (int) config('forum.reputation.points.answer_posted', 15);

        ($this->awardPoints)(ForumReputationPointInput::fromValidated([
            'user_id' => $answer->author_id,
            'points' => $points,
            'action' => 'answer_posted',
            'reference_type' => 'answer',
            'reference_id' => $answer->id,
        ]));
    }

    private function dispatchCreatedEvent(ForumAnswer $answer, ForumPostStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumAnswerCreated(
            answerId: $answer->id,
            threadId: $answer->thread_id,
            authorId: $answer->author_id,
            status: $status,
        )));
    }
}
