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
use Studeo\Forum\Events\ForumAnswerUpdated;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumImageAttachmentService;
use Studeo\Forum\Services\ForumModerationTransitionService;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Forum\Services\ForumProfanityFilterService;

final class UpdateForumAnswerAction
{
    public function __construct(
        private readonly ForumProfanityFilterService $filter,
        private readonly ForumModerationTransitionService $transitions,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumParticipationGuard $participation,
        private readonly ForumImageAttachmentService $images,
    ) {}

    /**
     * Update an answer body while preserving authorship and re-filtering active edits.
     */
    public function __invoke(ForumAnswer $answer, string $body, string $actorId): ForumAnswer
    {
        $this->authorize($actorId, $answer);

        return DB::transaction(function () use ($answer, $body, $actorId): ForumAnswer {
            $this->participation->ensureNotSuspended($actorId);
            $this->guardThreadIsOpen($answer->thread_id);
            $this->applyAnswerUpdate($answer, $body, $actorId);

            return $answer;
        });
    }

    private function applyAnswerUpdate(ForumAnswer $answer, string $body, string $actorId): void
    {
        $previousStatus = $answer->status;
        $newStatus = $this->resolveUpdatedStatus($previousStatus, $body);
        $this->persistAnswerUpdate($answer, $body, $newStatus);
        $this->images->syncForTarget('answer', $answer->id, $body, $actorId);
        $this->transitions->adjustCountersForStatusChange($answer, $previousStatus, $newStatus);
        $this->dispatchUpdatedEvent($answer, $actorId, $newStatus);
    }

    private function authorize(string $actorId, ForumAnswer $answer): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::AnswerUpdate, $answer->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update forum answers.');
        }
    }

    private function guardThreadIsOpen(int $threadId): void
    {
        $thread = ForumThread::query()->find($threadId);

        if ($thread === null) {
            throw ForumContentNotFoundException::thread();
        }

        if ($thread->is_locked) {
            throw ThreadLockedException::forAnswers();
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

    private function persistAnswerUpdate(ForumAnswer $answer, string $body, ForumPostStatus $status): void
    {
        $answer->body = $body;
        $answer->status = $status;
        $answer->save();
    }

    private function dispatchUpdatedEvent(ForumAnswer $answer, string $actorId, ForumPostStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumAnswerUpdated(
            answerId: $answer->id,
            threadId: $answer->thread_id,
            actorId: $actorId,
            status: $status,
        )));
    }
}
