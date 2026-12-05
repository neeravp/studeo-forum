<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Studeo\Forum\Data\ForumTagData;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;

/**
 * Retrieve forum tags ordered by publicly visible thread counts descending and name ascending.
 */
final class GetForumTagsQuery
{
    /**
     * Execute the tags query.
     *
     * @return Collection<int, ForumTagData>
     */
    public function __invoke(?int $limit = null): Collection
    {
        $builder = $this->initializeQuery();

        if ($limit !== null) {
            $builder->take($limit);
        }

        return $builder->get()->map(fn (ForumTag $tag): ForumTagData => ForumTagData::fromModel($tag));
    }

    /**
     * @return Builder<ForumTag>
     */
    private function initializeQuery(): Builder
    {
        return ForumTag::query()
            ->withCount(['threads' => fn (Builder $threadQuery): Builder => $this->scopePublicThreads($threadQuery)])
            ->orderByDesc('threads_count')
            ->orderBy('name');
    }

    /**
     * @param  Builder<ForumThread>  $threadQuery
     * @return Builder<ForumThread>
     */
    private function scopePublicThreads(Builder $threadQuery): Builder
    {
        return $threadQuery->publiclyVisible();
    }
}
