<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\StoreFlagRequest;
use Studeo\Forum\Http\Requests\ToggleReactionRequest;

final class InteractionController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
    ) {}

    public function toggleReaction(
        ToggleReactionRequest $request,
        ToggleForumReactionAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['user_id' => $this->actors->requireId()]);
            $result = $action(ForumReactionInput::fromValidated($payload));

            return new JsonResponse(['data' => $result]);
        });
    }

    public function storeFlag(StoreFlagRequest $request, FlagForumContentAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['user_id' => $this->actors->requireId()]);
            $flag = $action(ForumFlagInput::fromValidated($payload));

            return new JsonResponse([
                'data' => [
                    'id' => $flag->id,
                    'flaggable_type' => $flag->flaggable_type,
                    'flaggable_id' => $flag->flaggable_id,
                    'reason' => $flag->reason->value,
                ],
            ], 201);
        });
    }
}
