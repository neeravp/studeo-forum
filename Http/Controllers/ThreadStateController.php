<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Forum\Actions\LockForumThreadAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Actions\PinForumThreadAction;
use Studeo\Forum\Actions\ToggleForumThreadEnabledAction;
use Studeo\Forum\Actions\UnmarkBestAnswerAction;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumThread;

final class ThreadStateController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    public function pin(Request $request, ForumThread $thread, PinForumThreadAction $action): JsonResponse
    {
        $validated = $request->validate(['pinned' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $thread, $action): JsonResponse {
            $updated = $action($thread, $this->actors->requireId(), (bool) $validated['pinned']);

            return $this->threadResponse($updated);
        });
    }

    public function lock(Request $request, ForumThread $thread, LockForumThreadAction $action): JsonResponse
    {
        $validated = $request->validate(['locked' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $thread, $action): JsonResponse {
            $updated = $action($thread, $this->actors->requireId(), (bool) $validated['locked']);

            return $this->threadResponse($updated);
        });
    }

    public function enabled(
        Request $request,
        ForumThread $thread,
        ToggleForumThreadEnabledAction $action,
    ): JsonResponse {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $thread, $action): JsonResponse {
            $updated = $action($thread, $this->actors->requireId(), (bool) $validated['enabled']);

            return $this->threadResponse($updated);
        });
    }

    public function markBestAnswer(
        ForumThread $thread,
        ForumAnswer $answer,
        MarkBestAnswerAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($thread, $answer, $action): JsonResponse {
            $updated = $action($thread, $answer, $this->actors->requireId());

            return $this->threadResponse($updated);
        });
    }

    public function unmarkBestAnswer(ForumThread $thread, UnmarkBestAnswerAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($thread, $action): JsonResponse {
            $updated = $action($thread, $this->actors->requireId());

            return $this->threadResponse($updated);
        });
    }

    private function threadResponse(ForumThread $thread): JsonResponse
    {
        $loaded = $thread->load(['channel', 'tags', 'post']);
        $bodyHtml = $loaded->post !== null ? $this->markdown->render($loaded->post->body) : '';

        return new JsonResponse([
            'data' => ForumThreadData::fromModel($loaded, bodyHtml: $bodyHtml),
        ]);
    }
}
