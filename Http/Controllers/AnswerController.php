<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\DeleteForumAnswerAction;
use Studeo\Forum\Actions\UpdateForumAnswerAction;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAnswerData;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\StoreAnswerRequest;
use Studeo\Forum\Http\Requests\UpdateBodyRequest;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumThread;

final class AnswerController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    public function store(
        StoreAnswerRequest $request,
        ForumThread $thread,
        CreateForumAnswerAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $thread, $action): JsonResponse {
            $payload = array_merge($request->validated(), [
                'thread_id' => $thread->id,
                'author_id' => $this->actors->requireId(),
            ]);
            $answer = $action(ForumAnswerInput::fromValidated($payload));

            return new JsonResponse(['data' => ForumAnswerData::fromModel($answer, bodyHtml: $this->markdown->render($answer->body))], 201);
        });
    }

    public function update(
        UpdateBodyRequest $request,
        ForumAnswer $answer,
        UpdateForumAnswerAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $answer, $action): JsonResponse {
            $updated = $action($answer, (string) $request->validated('body'), $this->actors->requireId());

            return new JsonResponse(['data' => ForumAnswerData::fromModel($updated, bodyHtml: $this->markdown->render($updated->body))]);
        });
    }

    public function destroy(ForumAnswer $answer, DeleteForumAnswerAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($answer, $action): JsonResponse {
            $action($answer, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }
}
