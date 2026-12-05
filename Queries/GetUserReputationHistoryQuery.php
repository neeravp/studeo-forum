<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumReputationEntryData;
use Studeo\Forum\Models\ForumReputationLedger;

/**
 * Retrieve paginated reputation ledger history for a user, newest first, with single-batch actor resolution.
 */
final class GetUserReputationHistoryQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
    ) {}

    /**
     * @return LengthAwarePaginator<int, ForumReputationEntryData>
     */
    public function __invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $paginator = ForumReputationLedger::query()
            ->user($userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);

        /** @var Collection<int, ForumReputationLedger> $entries */
        $entries = collect($paginator->items());
        $actors = $entries->isEmpty() ? [] : $this->resolveActors($entries);
        $mapped = $entries->map(fn (ForumReputationLedger $entry): ForumReputationEntryData => ForumReputationEntryData::fromModel(
            $entry,
            $entry->actor_id !== null ? ($actors[$entry->actor_id] ?? null) : null,
        ));

        return new LengthAwarePaginator(
            $mapped,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()],
        );
    }

    /**
     * @param  Collection<int, ForumReputationLedger>  $entries
     * @return array<string, ForumAuthorData>
     */
    private function resolveActors(Collection $entries): array
    {
        /** @var list<string> $actorIds */
        $actorIds = array_values(array_unique(array_filter(
            $entries->pluck('actor_id')->all(),
            static fn (?string $id): bool => $id !== null,
        )));

        return $actorIds === [] ? [] : $this->authors->resolveAuthors($actorIds);
    }
}
