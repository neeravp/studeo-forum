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
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Support\Tables;

/**
 * Retrieve publicly visible forum discussion threads with channel, tag, status filtering, sorting, and pagination.
 */
final class GetChannelThreadsQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    /**
     * Execute the paginated threads query.
     *
     * @return LengthAwarePaginator<int, ForumThreadData>
     */
    public function __invoke(
        ?int $channelId = null,
        ?string $tagSlug = null,
        ?string $status = null,
        string $sort = 'latest',
        int $perPage = 20,
        ?int $page = null,
    ): LengthAwarePaginator {
        $builder = $this->initializeQuery();
        $this->applyFilters($builder, $channelId, $tagSlug, $status);
        $this->applySorting($builder, $sort);

        return $this->fetchAndMapResults($builder, $perPage, $page);
    }

    /**
     * @return Builder<ForumThread>
     */
    private function initializeQuery(): Builder
    {
        return ForumThread::query()
            ->with(['channel', 'tags', 'post'])
            ->publiclyVisible()
            ->orderByDesc('is_pinned');
    }

    /**
     * @param  Builder<ForumThread>  $query
     */
    private function applyFilters(Builder $query, ?int $channelId, ?string $tagSlug, ?string $status): void
    {
        $this->filterByChannel($query, $channelId);
        $this->filterByTag($query, $tagSlug);
        $this->filterByStatus($query, $status);
    }

    /**
     * @param  Builder<ForumThread>  $query
     */
    private function filterByChannel(Builder $query, ?int $channelId): void
    {
        if ($channelId !== null) {
            $query->where('channel_id', $channelId);
        }
    }

    /**
     * @param  Builder<ForumThread>  $query
     */
    private function filterByTag(Builder $query, ?string $tagSlug): void
    {
        if ($tagSlug !== null) {
            $query->whereHas('tags', fn (Builder $q) => $q->where('slug', $tagSlug));
        }
    }

    /**
     * @param  Builder<ForumThread>  $query
     */
    private function filterByStatus(Builder $query, ?string $status): void
    {
        if ($status === 'unanswered') {
            $query->unanswered();
        } elseif ($status === 'solved') {
            $query->solved();
        }
    }

    /**
     * @param  Builder<ForumThread>  $query
     */
    private function applySorting(Builder $query, string $sort): void
    {
        match ($sort) {
            'active' => $this->orderByLatestActivity($query),
            'popular' => $query->popular()->orderByDesc('id'),
            'unanswered' => $query->unanswered()->latest('created_at')->orderByDesc('id'),
            'solved' => $query->solved()->latest('created_at')->orderByDesc('id'),
            default => $query->latest('created_at')->orderByDesc('id'),
        };
    }

    /**
     * @param  Builder<ForumThread>  $query
     */
    private function orderByLatestActivity(Builder $query): void
    {
        $threadsTable = Tables::name('threads');
        $latestAnswers = ForumAnswer::query()
            ->select('thread_id')
            ->selectRaw('MAX(created_at) as latest_answer_at')
            ->where('status', ForumPostStatus::Active->value)
            ->groupBy('thread_id');

        $query->select("{$threadsTable}.*")
            ->leftJoinSub($latestAnswers, 'latest_answers', 'latest_answers.thread_id', '=', "{$threadsTable}.id")
            ->orderByRaw('COALESCE(latest_answers.latest_answer_at, updated_at) DESC')
            ->orderByDesc('id');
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
