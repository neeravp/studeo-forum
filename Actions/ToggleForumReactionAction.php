<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Contracts\ForumReactableContract;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumReactionResultData;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Events\ForumReactionToggled;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\SelfReactionNotAllowedException;
use Studeo\Forum\Exceptions\UnsupportedTargetTypeException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Forum\Services\ForumReactionReputationService;

final class ToggleForumReactionAction
{
    public function __construct(
        private readonly AwardForumReputationPointsAction $awardPoints,
        private readonly ForumAuthorizer $authorizer,
        private readonly ForumReactionReputationService $reputation,
        private readonly Dispatcher $events,
        private readonly ForumParticipationGuard $participation,
    ) {}

    /**
     * Toggle a scoped vote or bookmark reaction on a forum post, answer, or comment.
     */
    public function __invoke(ForumReactionInput $data): ForumReactionResultData
    {
        $this->authorizeReaction($data);

        return DB::transaction(function () use ($data): ForumReactionResultData {
            $this->participation->ensureNotSuspended($data->user_id);

            $requestedType = $data->type instanceof ForumReactionType ? $data->type : ForumReactionType::from($data->type);
            $result = $this->executeToggle($data, $requestedType);
            $this->dispatchToggledEvent($data, $requestedType, $result->action);

            return $result;
        });
    }

    private function authorizeReaction(ForumReactionInput $data): void
    {
        $context = new ForumAuthorizationContext(
            actorId: $data->user_id,
            ability: $this->resolveReactionAbility($data->reactable_type),
            subject: $data->reactable_id,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to react to this forum content.');
        }
    }

    private function resolveReactionAbility(string $reactableType): ForumAbility
    {
        return match ($reactableType) {
            'post' => ForumAbility::PostReact,
            'answer' => ForumAbility::AnswerReact,
            'comment' => ForumAbility::CommentReact,
            default => throw UnsupportedTargetTypeException::reactable($reactableType),
        };
    }

    private function executeToggle(ForumReactionInput $data, ForumReactionType $requestedType): ForumReactionResultData
    {
        $target = $this->resolveTargetModel($data->reactable_type, $data->reactable_id);
        $scope = $requestedType->scope();

        if ($this->isSelfVote($scope, $data->user_id, $target->getAuthorId())) {
            throw SelfReactionNotAllowedException::forVote();
        }

        $existing = $this->findExistingReaction($data, $scope);

        return $existing
            ? $this->handleExistingReaction($existing, $data, $target, $requestedType)
            : $this->handleNewReaction($data, $target, $requestedType);
    }

    private function resolveTargetModel(string $type, int $id): ForumReactableContract
    {
        $model = match ($type) {
            'post' => ForumPost::find($id),
            'answer' => ForumAnswer::find($id),
            'comment' => ForumComment::find($id),
            default => null,
        };

        if (! $model) {
            throw ForumContentNotFoundException::reactable($type, $id);
        }

        return $model;
    }

    private function isSelfVote(string $scope, string $userId, string $authorId): bool
    {
        return $scope === 'vote' && $userId === $authorId;
    }

    private function findExistingReaction(ForumReactionInput $data, string $scope): ?ForumReaction
    {
        return ForumReaction::query()
            ->where('user_id', $data->user_id)
            ->where('reactable_type', $data->reactable_type)
            ->where('reactable_id', $data->reactable_id)
            ->where('scope', $scope)
            ->lockForUpdate()
            ->first();
    }

    private function handleExistingReaction(ForumReaction $existing, ForumReactionInput $data, ForumReactableContract $target, ForumReactionType $requestedType): ForumReactionResultData
    {
        if ($existing->type === $requestedType) {
            $this->removeReaction($existing, $target, $data->reactable_type, $data->user_id);

            return new ForumReactionResultData(action: 'removed', reaction: null);
        }

        $this->switchReaction($existing, $target, $data->reactable_type, $data->user_id, $requestedType);

        return new ForumReactionResultData(action: 'switched', reaction: $existing);
    }

    private function handleNewReaction(ForumReactionInput $data, ForumReactableContract $target, ForumReactionType $requestedType): ForumReactionResultData
    {
        $reaction = ForumReaction::create([
            'user_id' => $data->user_id, 'reactable_type' => $data->reactable_type,
            'reactable_id' => $data->reactable_id, 'scope' => $requestedType->scope(), 'type' => $requestedType,
        ]);
        $this->applyReactionEffects($target, $requestedType, $data->reactable_type, $data->user_id, reverting: false);

        return new ForumReactionResultData(action: 'added', reaction: $reaction);
    }

    private function removeReaction(ForumReaction $existing, ForumReactableContract $target, string $reactableType, string $actorId): void
    {
        $this->applyReactionEffects($target, $existing->type, $reactableType, $actorId, reverting: true);
        $existing->delete();
    }

    private function switchReaction(ForumReaction $existing, ForumReactableContract $target, string $reactableType, string $actorId, ForumReactionType $newType): void
    {
        $this->applyReactionEffects($target, $existing->type, $reactableType, $actorId, reverting: true);
        $existing->type = $newType;
        $existing->save();
        $this->applyReactionEffects($target, $newType, $reactableType, $actorId, reverting: false);
    }

    private function applyReactionEffects(ForumReactableContract $target, ForumReactionType $type, string $reactableType, string $actorId, bool $reverting): void
    {
        $this->applyReactionCounter($target, $type, $reverting);
        foreach ($this->reputation->transitionsFor($target->getAuthorId(), $actorId, $type, $reactableType, $target->getId(), $reverting) as $transition) {
            ($this->awardPoints)($transition);
        }
    }

    private function applyReactionCounter(ForumReactableContract $target, ForumReactionType $type, bool $reverting): void
    {
        $apply = match ($type) {
            ForumReactionType::Like => $reverting ? $target->decrementLikes(...) : $target->incrementLikes(...),
            ForumReactionType::Dislike => $reverting ? $target->decrementDislikes(...) : $target->incrementDislikes(...),
            ForumReactionType::Bookmark => $reverting ? $target->decrementBookmarks(...) : $target->incrementBookmarks(...),
        };

        $apply();
    }

    private function dispatchToggledEvent(ForumReactionInput $data, ForumReactionType $type, string $action): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumReactionToggled(
            userId: $data->user_id,
            reactableType: $data->reactable_type,
            reactableId: $data->reactable_id,
            type: $type,
            scope: $type->scope(),
            action: $action,
        )));
    }
}
