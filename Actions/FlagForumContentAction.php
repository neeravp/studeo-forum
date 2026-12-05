<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Events\ForumContentFlagged;
use Studeo\Forum\Exceptions\DuplicateFlagException;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\UnsupportedTargetTypeException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Services\ForumModerationTransitionService;
use Studeo\Forum\Services\ForumParticipationGuard;

final class FlagForumContentAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly ForumModerationTransitionService $transitions,
        private readonly Dispatcher $events,
        private readonly ForumParticipationGuard $participation,
    ) {}

    /**
     * Submit a user report/flag against a forum post, answer, or comment and evaluate auto-quarantine.
     */
    public function __invoke(ForumFlagInput $data): ForumFlag
    {
        $this->authorize($data);

        return DB::transaction(function () use ($data): ForumFlag {
            $this->participation->ensureNotSuspended($data->user_id);
            $this->guardTargetExists($data->flaggable_type, $data->flaggable_id);
            $this->guardNoDuplicateUnresolvedFlag($data);

            $flag = $this->createFlagRecord($data);
            $quarantined = $this->evaluateAndQuarantineIfThresholdMet($data->flaggable_type, $data->flaggable_id);
            $this->dispatchFlaggedEvent($flag, $quarantined);

            return $flag;
        });
    }

    private function authorize(ForumFlagInput $data): void
    {
        $context = new ForumAuthorizationContext(
            actorId: $data->user_id,
            ability: $this->resolveFlagAbility($data->flaggable_type),
            subject: $data->flaggable_id,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to flag forum content.');
        }
    }

    private function resolveFlagAbility(string $type): ForumAbility
    {
        return match ($type) {
            'post' => ForumAbility::PostFlag,
            'answer' => ForumAbility::AnswerFlag,
            'comment' => ForumAbility::CommentFlag,
            default => throw UnsupportedTargetTypeException::flaggable($type),
        };
    }

    private function guardTargetExists(string $type, int $id): void
    {
        $exists = match ($type) {
            'post' => ForumPost::query()->whereKey($id)->lockForUpdate()->exists(),
            'answer' => ForumAnswer::query()->whereKey($id)->lockForUpdate()->exists(),
            'comment' => ForumComment::query()->whereKey($id)->lockForUpdate()->exists(),
            default => false,
        };

        if (! $exists) {
            throw ForumContentNotFoundException::flaggable($type, $id);
        }
    }

    private function guardNoDuplicateUnresolvedFlag(ForumFlagInput $data): void
    {
        $alreadyFlagged = ForumFlag::query()
            ->where('user_id', $data->user_id)
            ->where('flaggable_type', $data->flaggable_type)
            ->where('flaggable_id', $data->flaggable_id)
            ->unresolved()
            ->exists();

        if ($alreadyFlagged) {
            throw DuplicateFlagException::alreadyFlagged();
        }
    }

    private function createFlagRecord(ForumFlagInput $data): ForumFlag
    {
        return ForumFlag::create([
            'user_id' => $data->user_id,
            'flaggable_type' => $data->flaggable_type,
            'flaggable_id' => $data->flaggable_id,
            'reason' => $data->reason,
            'notes' => $data->notes,
        ]);
    }

    private function evaluateAndQuarantineIfThresholdMet(string $type, int $id): bool
    {
        $threshold = (int) config('forum.moderation.flag_threshold_for_quarantine', 3);
        $activeFlagsCount = $this->countUnresolvedFlags($type, $id);

        if ($activeFlagsCount < $threshold) {
            return false;
        }

        return $this->quarantineTarget($type, $id);
    }

    private function countUnresolvedFlags(string $type, int $id): int
    {
        return ForumFlag::query()
            ->where('flaggable_type', $type)
            ->where('flaggable_id', $id)
            ->unresolved()
            ->count();
    }

    private function quarantineTarget(string $type, int $id): bool
    {
        $query = $this->targetQuery($type);

        if ($query === null) {
            return false;
        }

        $activeQuarantined = $query
            ->where('id', $id)
            ->where('status', ForumPostStatus::Active->value)
            ->update(['status' => ForumPostStatus::Flagged->value]);

        if ($activeQuarantined > 0) {
            $this->transitions->decrementCounterForTarget($type, $id);

            return true;
        }

        return false;
    }

    /**
     * @return Builder<ForumPost>|Builder<ForumAnswer>|Builder<ForumComment>|null
     */
    private function targetQuery(string $type): ?Builder
    {
        return match ($type) {
            'post' => ForumPost::query(),
            'answer' => ForumAnswer::query(),
            'comment' => ForumComment::query(),
            default => null,
        };
    }

    private function dispatchFlaggedEvent(ForumFlag $flag, bool $quarantined): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumContentFlagged(
            flagId: $flag->id,
            userId: $flag->user_id,
            flaggableType: $flag->flaggable_type,
            flaggableId: $flag->flaggable_id,
            reason: $flag->reason,
            quarantined: $quarantined,
        )));
    }
}
