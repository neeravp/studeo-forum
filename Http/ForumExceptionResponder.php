<?php

declare(strict_types=1);

namespace Studeo\Forum\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Studeo\Forum\Exceptions\DuplicateFlagException;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\ForumException;
use Studeo\Forum\Exceptions\UserSuspendedException;

final class ForumExceptionResponder
{
    /**
     * @param  Closure(): JsonResponse  $callback
     */
    public function handle(Closure $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (ForumException $exception) {
            return $this->respond($exception);
        }
    }

    public function respond(ForumException $exception): JsonResponse
    {
        $status = match (true) {
            $exception instanceof ForumContentNotFoundException => 404,
            $exception instanceof UserSuspendedException => 403,
            $exception instanceof DuplicateFlagException => 409,
            default => 422,
        };

        return new JsonResponse(['message' => $exception->getMessage()], $status);
    }
}
