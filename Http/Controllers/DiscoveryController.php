<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Forum\Http\ActorContext;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetForumLeaderboardQuery;
use Studeo\Forum\Queries\GetPopularThreadsQuery;
use Studeo\Forum\Queries\GetRelatedThreadsQuery;
use Studeo\Forum\Queries\GetTrendingThreadsQuery;
use Studeo\Forum\Queries\GetUserBookmarksQuery;
use Studeo\Forum\Queries\GetUserReputationHistoryQuery;
use Studeo\Forum\Queries\SearchForumThreadsQuery;

final class DiscoveryController
{
    public function __construct(
        private readonly ActorContext $actors,
    ) {}

    public function popular(Request $request, GetPopularThreadsQuery $query): JsonResponse
    {
        $limit = $this->validatedLimit($request, 5);

        return new JsonResponse(['data' => $query($limit)->values()->all()]);
    }

    public function trending(Request $request, GetTrendingThreadsQuery $query): JsonResponse
    {
        $limit = $this->validatedLimit($request, 5);

        return new JsonResponse(['data' => $query($limit)->values()->all()]);
    }

    public function related(Request $request, string $slug, GetRelatedThreadsQuery $query): JsonResponse
    {
        $thread = ForumThread::query()->publiclyVisible()->where('slug', $slug)->first();

        if ($thread === null) {
            return new JsonResponse(['message' => 'Thread not found.'], 404);
        }

        $limit = $this->validatedLimit($request, 4);

        return new JsonResponse(['data' => $query($thread, $limit)->values()->all()]);
    }

    public function search(Request $request, SearchForumThreadsQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'required_without:term', 'string', 'max:255'],
            'term' => ['nullable', 'required_without:q', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $term = (string) ($validated['q'] ?? $validated['term'] ?? '');

        return new JsonResponse($query(
            term: $term,
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    public function leaderboard(Request $request, GetForumLeaderboardQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'period' => ['nullable', 'string', 'in:all_time,week,month'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $items = $query(
            period: (string) ($validated['period'] ?? 'all_time'),
            limit: (int) ($validated['limit'] ?? 10),
        );

        return new JsonResponse(['data' => $items->values()->all()]);
    }

    public function bookmarks(Request $request, GetUserBookmarksQuery $query): JsonResponse
    {
        [$perPage, $page] = $this->validatedPagination($request);

        return new JsonResponse($query($this->actors->requireId(), $perPage, $page));
    }

    public function reputation(Request $request, GetUserReputationHistoryQuery $query): JsonResponse
    {
        [$perPage, $page] = $this->validatedPagination($request);

        return new JsonResponse($query($this->actors->requireId(), $perPage, $page));
    }

    private function validatedLimit(Request $request, int $default): int
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return (int) ($validated['limit'] ?? $default);
    }

    /**
     * @return array{0: int, 1: ?int}
     */
    private function validatedPagination(Request $request): array
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return [
            (int) ($validated['per_page'] ?? 20),
            isset($validated['page']) ? (int) $validated['page'] : null,
        ];
    }
}
