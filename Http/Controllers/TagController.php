<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Forum\Actions\DeleteForumTagAction;
use Studeo\Forum\Actions\SaveForumTagAction;
use Studeo\Forum\Data\ForumTagData;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\SaveTagRequest;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Queries\GetForumTagsQuery;

final class TagController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
    ) {}

    public function index(Request $request, GetForumTagsQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : null;

        return new JsonResponse(['data' => $query($limit)->values()->all()]);
    }

    public function store(SaveTagRequest $request, SaveForumTagAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $tag = $action(ForumTagInput::fromValidated($request->validated()), $this->actors->requireId());

            return new JsonResponse(['data' => ForumTagData::fromModel($tag)], 201);
        });
    }

    public function update(SaveTagRequest $request, ForumTag $tag, SaveForumTagAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $tag, $action): JsonResponse {
            $updated = $action(ForumTagInput::fromValidated($request->validated()), $this->actors->requireId(), $tag);

            return new JsonResponse(['data' => ForumTagData::fromModel($updated)]);
        });
    }

    public function destroy(ForumTag $tag, DeleteForumTagAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($tag, $action): JsonResponse {
            $action($tag, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }
}
