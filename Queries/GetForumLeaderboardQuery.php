<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumLeaderboardData;
use Studeo\Forum\Models\ForumReputationLedger;

/**
 * Retrieve top forum mentors and contributors by reputation points.
 *
 * Conforms to CAP 1 (Narrative Pipeline) and CAP 5 (Immutable DTO read models).
 */
final class GetForumLeaderboardQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
    ) {}

    /**
     * Execute the leaderboard query.
     *
     * @return Collection<int, ForumLeaderboardData>
     */
    public function __invoke(string $period = 'all_time', int $limit = 10): Collection
    {
        $builder = $this->initializeQuery();
        $this->applyPeriodFilter($builder, $period);

        return $this->fetchAndMapResults($builder, $limit);
    }

    /**
     * @return Builder<ForumReputationLedger>
     */
    private function initializeQuery(): Builder
    {
        return ForumReputationLedger::query()
            ->select('user_id', DB::raw('SUM(points) as total_points'), DB::raw('COUNT(*) as activity_count'))
            ->groupBy('user_id');
    }

    /**
     * @param  Builder<ForumReputationLedger>  $query
     */
    private function applyPeriodFilter(Builder $query, string $period): void
    {
        if ($period === 'week') {
            $query->where('created_at', '>=', Carbon::now()->subDays(7));
        } elseif ($period === 'month') {
            $query->where('created_at', '>=', Carbon::now()->subDays(30));
        }
    }

    /**
     * @param  Builder<ForumReputationLedger>  $query
     * @return Collection<int, ForumLeaderboardData>
     */
    private function fetchAndMapResults(Builder $query, int $limit): Collection
    {
        $rows = $query->orderByDesc('total_points')
            ->take($limit)
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $authors = $this->resolveRowAuthors($rows);

        return $rows->map(fn (ForumReputationLedger $row): ForumLeaderboardData => $this->mapRow($row, $authors));
    }

    /**
     * @param  Collection<int, ForumReputationLedger>  $rows
     * @return array<string, ForumAuthorData>
     */
    private function resolveRowAuthors(Collection $rows): array
    {
        $authorIds = $this->extractAuthorIds($rows);

        return $authorIds === [] ? [] : $this->authors->resolveAuthors($authorIds);
    }

    /**
     * @param  Collection<int, ForumReputationLedger>  $rows
     * @return list<string>
     */
    private function extractAuthorIds(Collection $rows): array
    {
        $authorIds = [];

        foreach ($rows as $row) {
            $authorIds[] = (string) $row->user_id;
        }

        return array_values(array_unique($authorIds));
    }

    /**
     * @param  array<string, ForumAuthorData>  $authors
     */
    private function mapRow(ForumReputationLedger $row, array $authors): ForumLeaderboardData
    {
        $userId = (string) $row->user_id;

        return new ForumLeaderboardData(
            user_id: $userId,
            total_points: (int) $row->total_points,
            activity_count: (int) $row->activity_count,
            author: $authors[$userId] ?? null,
        );
    }
}
