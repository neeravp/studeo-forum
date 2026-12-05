<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumBookmarkData;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Support\Tables;

/**
 * Retrieve paginated bookmarks for a user across publicly visible active posts, answers, and comments.
 */
final class GetUserBookmarksQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    /**
     * @return LengthAwarePaginator<int, ForumBookmarkData>
     */
    public function __invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $paginator = $this->buildQuery($userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);

        return $this->hydratePaginator($paginator);
    }

    /**
     * @return Builder<ForumReaction>
     */
    private function buildQuery(string $userId): Builder
    {
        return ForumReaction::query()
            ->where('user_id', $userId)
            ->where('scope', 'bookmark')
            ->where(function (Builder $query): void {
                $this->applyVisiblePostFilter($query);
                $this->applyVisibleAnswerFilter($query);
                $this->applyVisibleCommentFilter($query);
            });
    }

    /**
     * @param  Builder<ForumReaction>  $query
     */
    private function applyVisiblePostFilter(Builder $query): void
    {
        $reactions = Tables::name('reactions');
        $posts = Tables::name('posts');
        $threads = Tables::name('threads');
        $channels = Tables::name('channels');

        $query->where(fn (Builder $sub) => $sub->where('reactable_type', 'post')->whereExists(
            fn (QueryBuilder $exists) => $exists->selectRaw('1')->from($posts)
                ->join($threads, "{$threads}.id", '=', "{$posts}.thread_id")
                ->join($channels, "{$channels}.id", '=', "{$threads}.channel_id")
                ->whereColumn("{$posts}.id", "{$reactions}.reactable_id")
                ->where("{$posts}.status", ForumPostStatus::Active->value)
                ->where("{$threads}.is_enabled", true)->where("{$channels}.is_enabled", true),
        ));
    }

    /**
     * @param  Builder<ForumReaction>  $query
     */
    private function applyVisibleAnswerFilter(Builder $query): void
    {
        $reactions = Tables::name('reactions');
        $answers = Tables::name('answers');
        $threads = Tables::name('threads');
        $channels = Tables::name('channels');
        $posts = Tables::name('posts');

        $query->orWhere(fn (Builder $sub) => $sub->where('reactable_type', 'answer')->whereExists(
            fn (QueryBuilder $exists) => $exists->selectRaw('1')->from($answers)
                ->join($threads, "{$threads}.id", '=', "{$answers}.thread_id")
                ->join($channels, "{$channels}.id", '=', "{$threads}.channel_id")
                ->join($posts, "{$posts}.thread_id", '=', "{$threads}.id")
                ->whereColumn("{$answers}.id", "{$reactions}.reactable_id")
                ->where("{$answers}.status", ForumPostStatus::Active->value)->where("{$posts}.status", ForumPostStatus::Active->value)
                ->where("{$threads}.is_enabled", true)->where("{$channels}.is_enabled", true),
        ));
    }

    /**
     * @param  Builder<ForumReaction>  $query
     */
    private function applyVisibleCommentFilter(Builder $query): void
    {
        $reactions = Tables::name('reactions');
        $comments = Tables::name('comments');
        $posts = Tables::name('posts');
        $threads = Tables::name('threads');
        $channels = Tables::name('channels');
        $answers = Tables::name('answers');

        $query->orWhere(fn (Builder $sub) => $sub->where('reactable_type', 'comment')->whereExists(
            fn (QueryBuilder $exists) => $exists->selectRaw('1')->from($comments)
                ->join($posts, "{$posts}.id", '=', "{$comments}.post_id")
                ->join($threads, "{$threads}.id", '=', "{$posts}.thread_id")
                ->join($channels, "{$channels}.id", '=', "{$threads}.channel_id")
                ->leftJoin($answers, "{$answers}.id", '=', "{$comments}.answer_id")
                ->whereColumn("{$comments}.id", "{$reactions}.reactable_id")
                ->where("{$comments}.status", ForumPostStatus::Active->value)->where("{$posts}.status", ForumPostStatus::Active->value)
                ->where("{$threads}.is_enabled", true)->where("{$channels}.is_enabled", true)
                ->where(fn (QueryBuilder $a) => $a->whereNull("{$comments}.answer_id")->orWhere("{$answers}.status", ForumPostStatus::Active->value)),
        ));
    }

    /**
     * @param  LengthAwarePaginator<int, ForumReaction>  $paginator
     * @return LengthAwarePaginator<int, ForumBookmarkData>
     */
    private function hydratePaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        /** @var Collection<int, ForumReaction> $reactions */
        $reactions = collect($paginator->items());
        $mapped = $reactions->isEmpty() ? collect() : $this->hydrateReactions($reactions);

        return new LengthAwarePaginator(
            $mapped,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()],
        );
    }

    /**
     * @param  Collection<int, ForumReaction>  $reactions
     * @return Collection<int, ForumBookmarkData>
     */
    private function hydrateReactions(Collection $reactions): Collection
    {
        $models = $this->loadTargets($reactions);
        $authors = $this->resolveTargetAuthors($models);

        return $reactions->map(fn (ForumReaction $reaction): ?ForumBookmarkData => $this->mapTarget(
            $reaction,
            $models[$reaction->reactable_type]->get($reaction->reactable_id) ?? null,
            $authors,
        ))->filter()->values();
    }

    /**
     * @param  Collection<int, ForumReaction>  $reactions
     * @return array<string, Collection<int, ForumPost|ForumAnswer|ForumComment>>
     */
    private function loadTargets(Collection $reactions): array
    {
        $postIds = $reactions->where('reactable_type', 'post')->pluck('reactable_id')->all();
        $answerIds = $reactions->where('reactable_type', 'answer')->pluck('reactable_id')->all();
        $commentIds = $reactions->where('reactable_type', 'comment')->pluck('reactable_id')->all();

        return [
            'post' => $postIds === [] ? collect() : ForumPost::query()->with('thread')->whereIn('id', $postIds)->get()->keyBy('id'),
            'answer' => $answerIds === [] ? collect() : ForumAnswer::query()->with('thread')->whereIn('id', $answerIds)->get()->keyBy('id'),
            'comment' => $commentIds === [] ? collect() : ForumComment::query()->with('post.thread')->whereIn('id', $commentIds)->get()->keyBy('id'),
        ];
    }

    /**
     * @param  array<string, Collection<int, ForumPost|ForumAnswer|ForumComment>>  $models
     * @return array<string, ForumAuthorData>
     */
    private function resolveTargetAuthors(array $models): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_unique(array_merge(
            $models['post']->pluck('author_id')->all(),
            $models['answer']->pluck('author_id')->all(),
            $models['comment']->pluck('author_id')->all(),
        )));

        return $ids === [] ? [] : $this->authors->resolveAuthors($ids);
    }

    /**
     * @param  array<string, ForumAuthorData>  $authors
     */
    private function mapTarget(ForumReaction $reaction, ForumPost|ForumAnswer|ForumComment|null $target, array $authors): ?ForumBookmarkData
    {
        if ($target === null) {
            return null;
        }

        $bodyHtml = $target instanceof ForumComment ? $this->markdown->renderInline($target->body) : $this->markdown->render($target->body);

        return ForumBookmarkData::fromTarget($reaction, $target, $bodyHtml, $authors[$target->author_id] ?? null);
    }
}
