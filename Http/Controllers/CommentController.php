<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\DeleteForumCommentAction;
use Studeo\Forum\Actions\UpdateForumCommentAction;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumCommentData;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\StoreCommentRequest;
use Studeo\Forum\Http\Requests\UpdateBodyRequest;
use Studeo\Forum\Models\ForumComment;

final class CommentController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    public function store(StoreCommentRequest $request, CreateForumCommentAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['author_id' => $this->actors->requireId()]);
            $comment = $action(ForumCommentInput::fromValidated($payload));

            return new JsonResponse(['data' => ForumCommentData::fromModel($comment, bodyHtml: $this->markdown->renderInline($comment->body))], 201);
        });
    }

    public function update(
        UpdateBodyRequest $request,
        ForumComment $comment,
        UpdateForumCommentAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $comment, $action): JsonResponse {
            $updated = $action($comment, (string) $request->validated('body'), $this->actors->requireId());

            return new JsonResponse(['data' => ForumCommentData::fromModel($updated, bodyHtml: $this->markdown->renderInline($updated->body))]);
        });
    }

    public function destroy(ForumComment $comment, DeleteForumCommentAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($comment, $action): JsonResponse {
            $action($comment, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }
}
