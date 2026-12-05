<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;

/**
 * Retrieve trending forum threads using time-decay gravity algorithm.
 *
 * Conforms to CAP 1 (Narrative Pipeline) and CAP 5 (Immutable DTO read models).
 */
final class GetTrendingThreadsQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    /**
     * Execute the trending threads query.
     *
     * @return Collection<int, ForumThreadData>
     */
    public function __invoke(int $limit = 5): Collection
    {
        $candidates = $this->fetchRecentCandidates();
        $ranked = $this->rankThreadsByGravity($candidates, $limit);

        return $this->mapToDataObjects($ranked);
    }

    /**
     * @return Collection<int, ForumThread>
     */
    private function fetchRecentCandidates(): Collection
    {
        return ForumThread::query()
            ->with(['channel', 'tags', 'post'])
            ->publiclyVisible()
            ->where('created_at', '>=', Carbon::now()->subDays(30))
            ->get();
    }

    /**
     * @param  Collection<int, ForumThread>  $threads
     * @return Collection<int, ForumThread>
     */
    private function rankThreadsByGravity(Collection $threads, int $limit): Collection
    {
        $gravity = (float) config('forum.search.trending_gravity_decay', 1.5);
        $viewsWeight = (float) config('forum.search.popular_views_weight', 0.1);

        return $threads->sortByDesc(
            fn (ForumThread $thread): float => $this->calculateGravityScore($thread, $gravity, $viewsWeight)
        )->take($limit)->values();
    }

    private function calculateGravityScore(ForumThread $thread, float $gravity, float $viewsWeight): float
    {
        $createdAt = $thread->created_at ?? Carbon::now();
        $ageInHours = max(0.0, $createdAt->diffInHours(Carbon::now()));
        $numerator = ($thread->post?->likes_count * 2) + ($thread->answers_count * 3) + ($thread->post?->comments_count * 3) + ($thread->views_count * $viewsWeight);
        $denominator = pow($ageInHours + 2, $gravity);

        return $numerator / $denominator;
    }

    /**
     * @param  Collection<int, ForumThread>  $threads
     * @return Collection<int, ForumThreadData>
     */
    private function mapToDataObjects(Collection $threads): Collection
    {
        if ($threads->isEmpty()) {
            return collect();
        }

        $authors = $this->resolveThreadAuthors($threads);

        return $threads->map(fn (ForumThread $thread): ForumThreadData => $this->mapThread($thread, $authors));
    }

    /**
     * @param  Collection<int, ForumThread>  $threads
     * @return array<string, ForumAuthorData>
     */
    private function resolveThreadAuthors(Collection $threads): array
    {
        $authorIds = $this->extractAuthorIds($threads);

        return $authorIds === [] ? [] : $this->authors->resolveAuthors($authorIds);
    }

    /**
     * @param  Collection<int, ForumThread>  $threads
     * @return list<string>
     */
    private function extractAuthorIds(Collection $threads): array
    {
        $authorIds = [];

        foreach ($threads as $thread) {
            $authorIds[] = $this->resolveRootPost($thread)->author_id;
        }

        return array_values(array_unique($authorIds));
    }

    /**
     * @param  array<string, ForumAuthorData>  $authors
     */
    private function mapThread(ForumThread $thread, array $authors): ForumThreadData
    {
        $post = $this->resolveRootPost($thread);

        return ForumThreadData::fromModel(
            thread: $thread,
            bodyHtml: $this->markdown->render($post->body),
            author: $authors[$post->author_id] ?? null,
            post: $post,
        );
    }

    private function resolveRootPost(ForumThread $thread): ForumPost
    {
        if (! $thread->relationLoaded('post') || $thread->post === null) {
            throw new RuntimeException("Expected eager-loaded root post on thread #{$thread->id}.");
        }

        return $thread->post;
    }
}
