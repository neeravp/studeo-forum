<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Studeo\Forum\Data\ForumChannelData;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumThread;

/**
 * Retrieve forum channels ordered by pinned state, sort order, and name with visible thread counts.
 */
final class GetForumChannelsQuery
{
    /**
     * Execute the channels query.
     *
     * @return Collection<int, ForumChannelData>
     */
    public function __invoke(bool $includeDisabled = false): Collection
    {
        $builder = $this->initializeQuery($includeDisabled);

        return $this->fetchAndMapResults($builder);
    }

    /**
     * @return Builder<ForumChannel>
     */
    private function initializeQuery(bool $includeDisabled): Builder
    {
        $query = ForumChannel::query()
            ->withCount(['threads' => fn (Builder $threadQuery): Builder => $this->applyVisibleThreadCountFilter($threadQuery)])
            ->ordered();

        if (! $includeDisabled) {
            $query->enabled();
        }

        return $query;
    }

    /**
     * @param  Builder<ForumThread>  $threadQuery
     * @return Builder<ForumThread>
     */
    private function applyVisibleThreadCountFilter(Builder $threadQuery): Builder
    {
        return $threadQuery->where('is_enabled', true)
            ->whereHas('post', fn (Builder $postQuery): Builder => $postQuery->where('status', ForumPostStatus::Active->value));
    }

    /**
     * @param  Builder<ForumChannel>  $query
     * @return Collection<int, ForumChannelData>
     */
    private function fetchAndMapResults(Builder $query): Collection
    {
        return $query->get()->map(fn (ForumChannel $channel): ForumChannelData => ForumChannelData::fromModel($channel));
    }
}
