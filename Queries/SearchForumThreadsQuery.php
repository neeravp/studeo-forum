<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use RuntimeException;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;

/**
 * Search publicly visible forum threads by keyword across title, active body, active answers, active comments, and tags.
 */
final class SearchForumThreadsQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    /**
     * Execute the paginated search query.
     *
     * @return LengthAwarePaginator<int, ForumThreadData>
     */
    public function __invoke(string $term, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        if (trim($term) === '') {
            return new LengthAwarePaginator([], 0, $perPage, $page ?? 1);
        }

        $wildcard = $this->prepareSearchWildcard($term);
        $builder = $this->initializeQuery();
        $this->applySearchCriteria($builder, $wildcard);

        return $this->fetchAndMapResults($builder, $perPage, $page);
    }

    private function prepareSearchWildcard(string $term): string
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($term)));

        return '%'.$escaped.'%';
    }

    /**
     * @return Builder<ForumThread>
     */
    private function initializeQuery(): Builder
    {
        return ForumThread::query()
            ->with(['channel', 'tags', 'post'])
            ->publiclyVisible()
            ->latest('created_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<ForumThread>  $query
     */
    private function applySearchCriteria(Builder $query, string $wildcard): void
    {
        $query->where(function (Builder $sub) use ($wildcard): void {
            $sub->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$wildcard])
                ->orWhereHas('post', fn (Builder $postQuery) => $postQuery->active()->whereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$wildcard]))
                ->orWhereHas('answers', fn (Builder $answerQuery) => $answerQuery->active()->whereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$wildcard]))
                ->orWhereHas('tags', fn (Builder $tagQuery) => $tagQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$wildcard]))
                ->orWhereHas('post.allComments', fn (Builder $commentQuery) => $this->applyActiveCommentSearch($commentQuery, $wildcard));
        });
    }

    /**
     * @param  Builder<ForumComment>  $commentQuery
     */
    private function applyActiveCommentSearch(Builder $commentQuery, string $wildcard): void
    {
        $commentQuery->active()
            ->whereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$wildcard])
            ->where(fn (Builder $parentFilter) => $parentFilter
                ->whereNull('answer_id')
                ->orWhereHas('answer', fn (Builder $answerQuery) => $answerQuery->active()));
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return LengthAwarePaginator<int, ForumThreadData>
     */
    private function fetchAndMapResults(Builder $query, int $perPage, ?int $page): LengthAwarePaginator
    {
        $paginator = $query->paginate(perPage: $perPage, page: $page);
        /** @var Collection<int, ForumThread> $threads */
        $threads = collect($paginator->items());
        $authors = $threads->isEmpty() ? [] : $this->resolveThreadAuthors($threads);
        $mapped = $threads->map(fn (ForumThread $thread): ForumThreadData => $this->mapThread($thread, $authors));

        return new LengthAwarePaginator(
            $mapped,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()],
        );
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
            $authorIds[] = $this->requireRootPost($thread)->author_id;
        }

        return array_values(array_unique($authorIds));
    }

    /**
     * @param  array<string, ForumAuthorData>  $authors
     */
    private function mapThread(ForumThread $thread, array $authors): ForumThreadData
    {
        $post = $this->requireRootPost($thread);

        return ForumThreadData::fromModel(
            thread: $thread,
            bodyHtml: $this->markdown->render($post->body),
            author: $authors[$post->author_id] ?? null,
            post: $post,
        );
    }

    private function requireRootPost(ForumThread $thread): ForumPost
    {
        if (! $thread->relationLoaded('post') || $thread->post === null) {
            throw new RuntimeException("Expected eager-loaded root post on thread #{$thread->id}.");
        }

        return $thread->post;
    }
}
