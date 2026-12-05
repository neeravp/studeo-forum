<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use RuntimeException;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Support\Tables;

/**
 * Retrieve related forum threads matching common tags or channel.
 *
 * Conforms to CAP 1 (Narrative Pipeline) and CAP 5 (Immutable DTO read models).
 */
final class GetRelatedThreadsQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    /**
     * Execute the related threads query.
     *
     * @return Collection<int, ForumThreadData>
     */
    public function __invoke(ForumThread $currentThread, int $limit = 4): Collection
    {
        $tagIds = $this->extractTagIds($currentThread);
        $builder = $this->initializeQuery($currentThread);
        $this->applySimilarityCriteria($builder, $currentThread, $tagIds);

        return $this->fetchAndMapResults($builder, $limit);
    }

    /**
     * @return array<int, int>
     */
    private function extractTagIds(ForumThread $thread): array
    {
        return $thread->tags->pluck('id')->all();
    }

    /**
     * @return Builder<ForumThread>
     */
    private function initializeQuery(ForumThread $thread): Builder
    {
        return ForumThread::query()
            ->with(['channel', 'tags', 'post'])
            ->publiclyVisible()
            ->where('id', '!=', $thread->id)
            ->latest('created_at');
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @param  array<int, int>  $tagIds
     */
    private function applySimilarityCriteria(Builder $query, ForumThread $thread, array $tagIds): void
    {
        $query->where(function (Builder $sub) use ($thread, $tagIds): void {
            $sub->where('channel_id', $thread->channel_id);

            if ($tagIds !== []) {
                $sub->orWhereHas('tags', fn (Builder $tagQuery) => $tagQuery->whereIn(Tables::name('tags').'.id', $tagIds));
            }
        });
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Collection<int, ForumThreadData>
     */
    private function fetchAndMapResults(Builder $query, int $limit): Collection
    {
        $threads = $query->take($limit)->get();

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
