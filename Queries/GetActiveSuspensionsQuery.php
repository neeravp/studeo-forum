<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumUserSuspensionData;
use Studeo\Forum\Models\ForumUserSuspension;

/**
 * Retrieve paginated active user suspensions newest first with single-batch author resolution.
 */
final class GetActiveSuspensionsQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
    ) {}

    /**
     * @return LengthAwarePaginator<int, ForumUserSuspensionData>
     */
    public function __invoke(int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $paginator = ForumUserSuspension::query()
            ->active()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);

        /** @var Collection<int, ForumUserSuspension> $suspensions */
        $suspensions = collect($paginator->items());
        $authors = $suspensions->isEmpty() ? [] : $this->resolveUsers($suspensions);
        $mapped = $suspensions->map(fn (ForumUserSuspension $suspension): ForumUserSuspensionData => ForumUserSuspensionData::fromModel(
            $suspension,
            $authors[$suspension->user_id] ?? null,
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
     * @param  Collection<int, ForumUserSuspension>  $suspensions
     * @return array<string, ForumAuthorData>
     */
    private function resolveUsers(Collection $suspensions): array
    {
        /** @var list<string> $userIds */
        $userIds = array_values(array_unique(array_filter(
            $suspensions->pluck('user_id')->all(),
            static fn (?string $id): bool => $id !== null,
        )));

        return $userIds === [] ? [] : $this->authors->resolveAuthors($userIds);
    }
}
