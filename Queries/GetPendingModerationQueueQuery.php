<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumModerationFlagData;
use Studeo\Forum\Data\ForumModerationItemData;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Support\Tables;

/**
 * Retrieve paginated moderation items across posts, answers, and comments (pending, flagged, or with unresolved flags).
 */
final class GetPendingModerationQueueQuery
{
    /** @var array<string, string> */
    private const array TYPE_TABLES = ['post' => 'posts', 'answer' => 'answers', 'comment' => 'comments'];

    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    /**
     * @param  list<string>|string|null  $type
     * @return LengthAwarePaginator<int, ForumModerationItemData>
     */
    public function __invoke(array|string|null $type = null, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $types = $this->resolveTargetTypes($type);
        if ($types === []) {
            return new LengthAwarePaginator([], 0, $perPage, $page ?? 1);
        }

        $paginator = $this->buildQueueQuery($types)->orderByDesc('created_at')->orderByDesc('content_id')->paginate($perPage, ['*'], 'page', $page);

        return $this->hydratePaginator($paginator);
    }

    /**
     * @param  list<string>|string|null  $type
     * @return list<string>
     */
    private function resolveTargetTypes(array|string|null $type): array
    {
        if (is_array($type)) {
            return array_values(array_unique(array_filter($type, $this->isValidQueueType(...))));
        }

        return match ($type) {
            null => ['post', 'answer', 'comment'],
            'post', 'answer', 'comment' => [$type],
            default => [],
        };
    }

    /**
     * @phpstan-assert-if-true 'post'|'answer'|'comment' $item
     */
    private function isValidQueueType(mixed $item): bool
    {
        return is_string($item) && in_array($item, ['post', 'answer', 'comment'], true);
    }

    /** @param non-empty-list<string> $types */
    private function buildQueueQuery(array $types): Builder
    {
        $union = $this->buildBranchQuery($types[0]);
        foreach (array_slice($types, 1) as $branchType) {
            $union->unionAll($this->buildBranchQuery($branchType));
        }

        return DB::query()->fromSub($union, 'moderation_queue');
    }

    private function buildBranchQuery(string $type): Builder
    {
        $table = Tables::name(self::TYPE_TABLES[$type]);
        $flagsTable = Tables::name('flags');
        $select = match ($type) {
            'post' => "'post' as content_type, id as content_id, created_at",
            'answer' => "'answer' as content_type, id as content_id, created_at",
            default => "'comment' as content_type, id as content_id, created_at",
        };

        return DB::table($table)->selectRaw($select)->where(function (Builder $query) use ($table, $flagsTable, $type): void {
            $query->whereIn("{$table}.status", [ForumPostStatus::PendingModeration->value, ForumPostStatus::Flagged->value])
                ->orWhereExists(function (Builder $flagQuery) use ($table, $flagsTable, $type): void {
                    $flagQuery->selectRaw('1')->from($flagsTable)->where("{$flagsTable}.flaggable_type", $type)
                        ->whereColumn("{$flagsTable}.flaggable_id", "{$table}.id")->whereNull("{$flagsTable}.resolved_at");
                });
        });
    }

    /** @param LengthAwarePaginator<int, mixed> $paginator
     * @return LengthAwarePaginator<int, ForumModerationItemData> */
    private function hydratePaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        /** @var Collection<int, object{content_type: string, content_id: int|string}> $rows */
        $rows = collect($paginator->items());
        $mapped = $rows->isEmpty() ? collect() : $this->hydrateRows($rows);

        return new LengthAwarePaginator($mapped, $paginator->total(), $paginator->perPage(), $paginator->currentPage(), ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()]);
    }

    /** @param Collection<int, object{content_type: string, content_id: int|string}> $rows
     * @return Collection<int, ForumModerationItemData> */
    private function hydrateRows(Collection $rows): Collection
    {
        $groupedIds = $this->groupIdsByType($rows);
        $models = $this->loadTargetModels($groupedIds);
        $flags = $this->loadGroupedFlags($groupedIds);
        $authors = $this->resolvePageAuthors($models);

        return $rows->map(fn (object $row): ?ForumModerationItemData => $this->mapTarget(
            $models[$row->content_type]->get((int) $row->content_id),
            $flags["{$row->content_type}:{$row->content_id}"] ?? [],
            $authors,
        ))->filter()->values();
    }

    /** @param Collection<int, object{content_type: string, content_id: int|string}> $rows
     * @return array<string, list<int>> */
    private function groupIdsByType(Collection $rows): array
    {
        $grouped = ['post' => [], 'answer' => [], 'comment' => []];
        foreach ($rows as $row) {
            $grouped[$row->content_type][] = (int) $row->content_id;
        }

        return $grouped;
    }

    /** @param array<string, list<int>> $groupedIds
     * @return array<string, Collection<int, ForumPost|ForumAnswer|ForumComment>> */
    private function loadTargetModels(array $groupedIds): array
    {
        return [
            'post' => $groupedIds['post'] === [] ? collect() : ForumPost::query()->with('thread')->whereIn('id', $groupedIds['post'])->get()->keyBy('id'),
            'answer' => $groupedIds['answer'] === [] ? collect() : ForumAnswer::query()->with('thread')->whereIn('id', $groupedIds['answer'])->get()->keyBy('id'),
            'comment' => $groupedIds['comment'] === [] ? collect() : ForumComment::query()->with('post.thread')->whereIn('id', $groupedIds['comment'])->get()->keyBy('id'),
        ];
    }

    /** @param array<string, list<int>> $groupedIds
     * @return array<string, list<ForumModerationFlagData>> */
    private function loadGroupedFlags(array $groupedIds): array
    {
        $flags = ForumFlag::query()->unresolved()->where(function (EloquentBuilder $query) use ($groupedIds): void {
            foreach ($groupedIds as $type => $ids) {
                $this->appendFlagTargetFilter($query, $type, $ids);
            }
        })->orderBy('created_at')->orderBy('id')->get();

        $grouped = [];
        foreach ($flags as $flag) {
            $grouped["{$flag->flaggable_type}:{$flag->flaggable_id}"][] = ForumModerationFlagData::fromModel($flag);
        }

        return $grouped;
    }

    /** @param EloquentBuilder<ForumFlag> $query
     * @param list<int> $ids */
    private function appendFlagTargetFilter(EloquentBuilder $query, string $type, array $ids): void
    {
        if ($ids !== []) {
            $query->orWhere(fn (EloquentBuilder $sub) => $sub->where('flaggable_type', $type)->whereIn('flaggable_id', $ids));
        }
    }

    /** @param array<string, Collection<int, ForumPost|ForumAnswer|ForumComment>> $models
     * @return array<string, ForumAuthorData> */
    private function resolvePageAuthors(array $models): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_unique(array_merge($models['post']->pluck('author_id')->all(), $models['answer']->pluck('author_id')->all(), $models['comment']->pluck('author_id')->all())));

        return $ids === [] ? [] : $this->authors->resolveAuthors($ids);
    }

    /** @param list<ForumModerationFlagData> $flags
     * @param array<string, ForumAuthorData> $authors */
    private function mapTarget(ForumPost|ForumAnswer|ForumComment|null $target, array $flags, array $authors): ?ForumModerationItemData
    {
        if ($target === null) {
            return null;
        }

        $bodyHtml = $target instanceof ForumComment ? $this->markdown->renderInline($target->body) : $this->markdown->render($target->body);

        return ForumModerationItemData::fromTarget($target, $bodyHtml, $flags, $authors[$target->author_id] ?? null);
    }
}
