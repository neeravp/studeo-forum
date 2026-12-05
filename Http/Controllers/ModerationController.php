<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Forum\Actions\ModerateForumContentAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Actions\UnsuspendForumUserAction;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\UnsupportedTargetTypeException;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\ModerateContentRequest;
use Studeo\Forum\Http\Requests\SuspendUserRequest;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Queries\GetActiveSuspensionsQuery;
use Studeo\Forum\Queries\GetPendingModerationQueueQuery;

final class ModerationController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
    ) {}

    public function queue(Request $request, GetPendingModerationQueueQuery $query, ForumAuthorizer $authorizer): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', 'string', 'in:post,answer,comment'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $type = isset($validated['type']) ? (string) $validated['type'] : null;
        $authorizedTypes = $this->resolveAuthorizedQueueTypes($authorizer, $this->actors->requireId(), $type);

        return new JsonResponse($query(
            type: $authorizedTypes,
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    public function moderate(
        ModerateContentRequest $request,
        string $type,
        int $id,
        ModerateForumContentAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $type, $id, $action): JsonResponse {
            $target = $this->resolveModerationTarget($type, $id);
            $status = ForumPostStatus::from((string) $request->validated('status'));
            $moderated = $action($target, $status, $this->actors->requireId());

            return new JsonResponse([
                'data' => [
                    'content_type' => $type,
                    'content_id' => $moderated->id,
                    'status' => $moderated->status->value,
                ],
            ]);
        });
    }

    public function suspend(SuspendUserRequest $request, SuspendForumUserAction $action): JsonResponse
    {
        $validated = $request->validated();
        $until = isset($validated['suspended_until']) ? (string) $validated['suspended_until'] : null;

        return $this->responder->handle(function () use ($validated, $until, $action): JsonResponse {
            $suspension = $action(
                (string) $validated['user_id'],
                (string) $validated['reason'],
                $this->actors->requireId(),
                $until,
            );

            return new JsonResponse([
                'data' => [
                    'id' => $suspension->id,
                    'user_id' => $suspension->user_id,
                    'reason' => $suspension->reason,
                    'suspended_until' => $suspension->suspended_until?->toIso8601String(),
                ],
            ], 201);
        });
    }

    public function unsuspend(string $userId, UnsuspendForumUserAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($userId, $action): JsonResponse {
            $unsuspended = $action($userId, $this->actors->requireId());

            return new JsonResponse(['data' => ['unsuspended' => $unsuspended]]);
        });
    }

    public function suspensions(
        Request $request,
        GetActiveSuspensionsQuery $query,
        ForumAuthorizer $authorizer,
    ): JsonResponse {
        if (! $this->allowsModeration($authorizer, $this->actors->requireId(), ForumAbility::UserSuspend)) {
            throw new AuthorizationException('You are not authorized to view active forum suspensions.');
        }

        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return new JsonResponse($query(
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    /**
     * @return list<string>
     */
    private function resolveAuthorizedQueueTypes(ForumAuthorizer $authorizer, string $actorId, ?string $type): array
    {
        if ($type !== null) {
            return $this->authorizeRequestedQueueType($authorizer, $actorId, $type);
        }

        $allowed = $this->grantedQueueTypes($authorizer, $actorId);

        if ($allowed === []) {
            throw new AuthorizationException('You are not authorized to inspect the forum moderation queue.');
        }

        return $allowed;
    }

    /**
     * @return list<string>
     */
    private function authorizeRequestedQueueType(ForumAuthorizer $authorizer, string $actorId, string $type): array
    {
        $ability = match ($type) {
            'post' => ForumAbility::PostModerate,
            'answer' => ForumAbility::AnswerModerate,
            default => ForumAbility::CommentModerate,
        };

        if (! $this->allowsModeration($authorizer, $actorId, $ability)) {
            throw new AuthorizationException('You are not authorized to inspect the forum moderation queue.');
        }

        return [$type];
    }

    /**
     * @return list<string>
     */
    private function grantedQueueTypes(ForumAuthorizer $authorizer, string $actorId): array
    {
        $abilities = [
            'post' => ForumAbility::PostModerate,
            'answer' => ForumAbility::AnswerModerate,
            'comment' => ForumAbility::CommentModerate,
        ];
        $allowed = [];

        foreach ($abilities as $type => $ability) {
            if ($this->allowsModeration($authorizer, $actorId, $ability)) {
                $allowed[] = $type;
            }
        }

        return $allowed;
    }

    private function allowsModeration(ForumAuthorizer $authorizer, string $actorId, ForumAbility $ability): bool
    {
        return $authorizer->allows(new ForumAuthorizationContext($actorId, $ability));
    }

    private function resolveModerationTarget(string $type, int $id): ForumPost|ForumAnswer|ForumComment
    {
        return match ($type) {
            'post' => ForumPost::query()->find($id) ?? throw ForumContentNotFoundException::post(),
            'answer' => ForumAnswer::query()->find($id) ?? throw ForumContentNotFoundException::answer(),
            'comment' => ForumComment::query()->find($id) ?? throw ForumContentNotFoundException::comment(),
            default => throw UnsupportedTargetTypeException::moderatable($type),
        };
    }
}
