<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\SaveThreadRequest;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetChannelThreadsQuery;
use Studeo\Forum\Queries\GetThreadBySlugQuery;

final class ThreadController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    public function index(Request $request, GetChannelThreadsQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'channel_id' => ['nullable', 'integer', 'min:1'],
            'tag' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:unanswered,solved'],
            'sort' => ['nullable', 'string', 'in:latest,active,popular,unanswered,solved'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return new JsonResponse($query(
            channelId: isset($validated['channel_id']) ? (int) $validated['channel_id'] : null,
            tagSlug: isset($validated['tag']) ? (string) $validated['tag'] : null,
            status: isset($validated['status']) ? (string) $validated['status'] : null,
            sort: (string) ($validated['sort'] ?? 'latest'),
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    public function show(Request $request, string $slug, GetThreadBySlugQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'answer_sort' => ['nullable', 'string', 'in:votes,newest,oldest'],
        ]);

        $detail = $query(
            $slug,
            $this->actors->optionalId(),
            (string) ($validated['answer_sort'] ?? 'votes'),
        );

        if ($detail === null) {
            return new JsonResponse(['message' => 'Thread not found.'], 404);
        }

        return new JsonResponse(['data' => $detail]);
    }

    public function store(SaveThreadRequest $request, CreateForumThreadAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['author_id' => $this->actors->requireId()]);
            $thread = $action(ForumThreadInput::fromValidated($payload));
            $bodyHtml = $thread->post !== null ? $this->markdown->render($thread->post->body) : '';

            return new JsonResponse(['data' => ForumThreadData::fromModel($thread, bodyHtml: $bodyHtml)], 201);
        });
    }

    public function update(
        SaveThreadRequest $request,
        ForumThread $thread,
        UpdateForumThreadAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $thread, $action): JsonResponse {
            $actorId = $this->actors->requireId();
            $payload = array_merge($request->validated(), ['author_id' => $actorId]);
            $updated = $action($thread, ForumThreadInput::fromValidated($payload), $actorId);
            $bodyHtml = $updated->post !== null ? $this->markdown->render($updated->post->body) : '';

            return new JsonResponse(['data' => ForumThreadData::fromModel($updated, bodyHtml: $bodyHtml)]);
        });
    }

    public function destroy(ForumThread $thread, DeleteForumThreadAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($thread, $action): JsonResponse {
            $action($thread, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }
}
