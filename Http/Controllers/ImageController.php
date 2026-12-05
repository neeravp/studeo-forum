<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Studeo\Forum\Actions\UploadForumImageAction;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Http\ForumExceptionResponder;
use Studeo\Forum\Http\Requests\UploadImageRequest;

final class ImageController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly ForumExceptionResponder $responder,
    ) {}

    public function store(UploadImageRequest $request, UploadForumImageAction $action): JsonResponse
    {
        $file = $request->file('image');

        if (! $file instanceof UploadedFile) {
            return new JsonResponse(['message' => 'A valid uploaded image file is required.'], 422);
        }

        return $this->responder->handle(function () use ($file, $action): JsonResponse {
            $uploaded = $action($file, $this->actors->requireId());

            return new JsonResponse(['data' => $uploaded], 201);
        });
    }
}
