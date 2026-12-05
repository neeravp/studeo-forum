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
use Studeo\Forum\Events\ForumContentModerated;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Services\ForumModerationTransitionService;

final class ModerateForumContentAction
{
    public function __construct(
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumModerationTransitionService $transitions,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Moderate a post, answer, or comment, adjusting counters, resolving flags, and awarding first-approval points.
     */
    public function __invoke(
        ForumPost|ForumAnswer|ForumComment $content,
        ForumPostStatus $status,
        string $actorId,
    ): ForumPost|ForumAnswer|ForumComment {
        $this->authorize($actorId, $content);

        return DB::transaction(fn (): ForumPost|ForumAnswer|ForumComment => $this->applyModeration($content, $status, $actorId));
    }

    private function applyModeration(
        ForumPost|ForumAnswer|ForumComment $content,
        ForumPostStatus $status,
        string $actorId,
    ): ForumPost|ForumAnswer|ForumComment {
        $previousStatus = $content->status;
        $wasNeverApproved = $content->approved_at === null;
        $contentType = $this->resolveContentType($content);

        $this->applyStatus($content, $status);
        $resolvedFlags = $this->resolvePendingFlags($contentType, $content->id);
        $this->finalizeModerationEffects($content, $contentType, $actorId, $previousStatus, $status, $wasNeverApproved, $resolvedFlags);

        return $content;
    }

    private function finalizeModerationEffects(
        ForumPost|ForumAnswer|ForumComment $content,
        string $contentType,
        string $actorId,
        ForumPostStatus $previousStatus,
        ForumPostStatus $status,
        bool $wasNeverApproved,
        int $resolvedFlags,
    ): void {
        $this->transitions->adjustCountersForStatusChange($content, $previousStatus, $status);
        $this->awardFirstApprovalIfEligible($content, $previousStatus, $status, $wasNeverApproved);
        $this->dispatchModeratedEventIfChanged($content, $contentType, $actorId, $previousStatus, $status, $resolvedFlags);
    }

    private function authorize(string $actorId, ForumPost|ForumAnswer|ForumComment $content): void
    {
        $ability = match (true) {
            $content instanceof ForumPost => ForumAbility::PostModerate,
            $content instanceof ForumAnswer => ForumAbility::AnswerModerate,
            $content instanceof ForumComment => ForumAbility::CommentModerate,
        };

        $context = new ForumAuthorizationContext($actorId, $ability, $content->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to moderate this forum content.');
        }
    }

    private function resolveContentType(ForumPost|ForumAnswer|ForumComment $content): string
    {
        return match (true) {
            $content instanceof ForumPost => 'post',
            $content instanceof ForumAnswer => 'answer',
            $content instanceof ForumComment => 'comment',
        };
    }

    private function applyStatus(ForumPost|ForumAnswer|ForumComment $content, ForumPostStatus $status): void
    {
        $content->status = $status;

        if ($this->shouldApprove($content, $status)) {
            $content->approved_at = now();
        }

        $content->save();
    }

    private function shouldApprove(ForumPost|ForumAnswer|ForumComment $content, ForumPostStatus $status): bool
    {
        return $status === ForumPostStatus::Active && $content->approved_at === null;
    }

    private function resolvePendingFlags(string $contentType, int $contentId): int
    {
        return ForumFlag::query()
            ->where('flaggable_type', $contentType)
            ->where('flaggable_id', $contentId)
            ->unresolved()
            ->update(['resolved_at' => now()]);
    }

    private function awardFirstApprovalIfEligible(
        ForumPost|ForumAnswer|ForumComment $content,
        ForumPostStatus $previousStatus,
        ForumPostStatus $newStatus,
        bool $wasNeverApproved,
    ): void {
        $input = $this->transitions->firstApprovalReputationInput($content, $previousStatus, $newStatus, $wasNeverApproved);

        if ($input !== null) {
            ($this->awardPoints)($input);
        }
    }

    private function dispatchModeratedEventIfChanged(
        ForumPost|ForumAnswer|ForumComment $content,
        string $contentType,
        string $actorId,
        ForumPostStatus $previousStatus,
        ForumPostStatus $status,
        int $resolvedFlags,
    ): void {
        if ($this->wasNoOpTransition($previousStatus, $status, $resolvedFlags)) {
            return;
        }

        $threadId = $this->resolveThreadId($content);

        DB::afterCommit(fn () => $this->events->dispatch(new ForumContentModerated(
            contentType: $contentType,
            contentId: $content->id,
            threadId: $threadId,
            actorId: $actorId,
            previousStatus: $previousStatus,
            status: $status,
        )));
    }

    private function wasNoOpTransition(
        ForumPostStatus $previousStatus,
        ForumPostStatus $status,
        int $resolvedFlags,
    ): bool {
        return $previousStatus === $status && $resolvedFlags === 0;
    }

    private function resolveThreadId(ForumPost|ForumAnswer|ForumComment $content): int
    {
        if (! $content instanceof ForumComment) {
            return $content->thread_id;
        }

        return (int) ($content->post()->value('thread_id') ?? 0);
    }
}
