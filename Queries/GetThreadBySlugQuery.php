<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAnswerData;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumCommentData;
use Studeo\Forum\Data\ForumPostData;
use Studeo\Forum\Data\ForumThreadDetailData;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Models\ForumThread;

/**
 * Retrieve a full Q&A thread detail graph by slug with single-batch author resolution, Markdown HTML, and viewer state.
 */
final class GetThreadBySlugQuery
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumMarkdownRenderer $markdown,
    ) {}

    public function __invoke(string $slug, ?string $viewerId = null, string $answerSort = 'votes'): ?ForumThreadDetailData
    {
        $thread = $this->findThreadBySlug($slug);
        if ($thread === null) {
            return null;
        }

        $post = $thread->post;
        if ($post === null) {
            return null;
        }

        $answers = $this->sortAnswers($thread->answers, $thread->best_answer_id, $answerSort);
        $visibleBestAnswerId = $this->resolveVisibleBestAnswerId($thread->best_answer_id, $answers);
        $authors = $this->resolveAllAuthors($post, $answers);
        $reactions = $this->fetchViewerReactions($viewerId, $post, $answers);

        return ForumThreadDetailData::fromModel(
            thread: $thread,
            question: $this->buildQuestionData($post, $authors, $reactions),
            answers: $answers->map(fn (ForumAnswer $answer): ForumAnswerData => $this->buildAnswerData($answer, $visibleBestAnswerId, $authors, $reactions))->values()->all(),
            bestAnswerId: $visibleBestAnswerId,
        );
    }

    /** @param Collection<int, ForumAnswer> $answers */
    private function resolveVisibleBestAnswerId(?int $bestAnswerId, Collection $answers): ?int
    {
        return ($bestAnswerId !== null && $answers->contains('id', $bestAnswerId)) ? $bestAnswerId : null;
    }

    private function findThreadBySlug(string $slug): ?ForumThread
    {
        return ForumThread::query()
            ->publiclyVisible()
            ->with([
                'channel',
                'tags',
                'post' => fn ($q) => $q->active()->with(['comments' => fn ($c) => $c->active()->orderBy('created_at')->orderBy('id')]),
                'answers' => fn ($q) => $q->active()->with(['comments' => fn ($c) => $c->active()->orderBy('created_at')->orderBy('id')]),
            ])
            ->where('slug', $slug)
            ->first();
    }

    /** @param Collection<int, ForumAnswer> $answers
     * @return Collection<int, ForumAnswer> */
    private function sortAnswers(Collection $answers, ?int $bestAnswerId, string $answerSort): Collection
    {
        $sorted = $answers->all();
        usort($sorted, fn (ForumAnswer $a, ForumAnswer $b): int => $this->compareAnswers($a, $b, $bestAnswerId, $answerSort));

        return collect($sorted);
    }

    private function compareAnswers(ForumAnswer $a, ForumAnswer $b, ?int $bestAnswerId, string $answerSort): int
    {
        $bestCmp = ($b->id === $bestAnswerId ? 1 : 0) <=> ($a->id === $bestAnswerId ? 1 : 0);
        if ($bestCmp !== 0) {
            return $bestCmp;
        }

        return match ($answerSort) {
            'newest' => [$b->created_at?->getTimestamp() ?? 0, $b->id] <=> [$a->created_at?->getTimestamp() ?? 0, $a->id],
            'oldest' => [$a->created_at?->getTimestamp() ?? 0, $a->id] <=> [$b->created_at?->getTimestamp() ?? 0, $b->id],
            default => [($b->likes_count - $b->dislikes_count), $a->created_at?->getTimestamp() ?? 0, $a->id]
                <=> [($a->likes_count - $a->dislikes_count), $b->created_at?->getTimestamp() ?? 0, $b->id],
        };
    }

    /** @param Collection<int, ForumAnswer> $answers
     * @return array<string, ForumAuthorData> */
    private function resolveAllAuthors(ForumPost $post, Collection $answers): array
    {
        $ids = [$post->author_id, ...$post->comments->pluck('author_id')->all()];
        foreach ($answers as $answer) {
            $ids = array_merge($ids, [$answer->author_id], $answer->comments->pluck('author_id')->all());
        }
        $uniqueIds = array_values(array_unique($ids));

        return $uniqueIds === [] ? [] : $this->authors->resolveAuthors($uniqueIds);
    }

    /** @param Collection<int, ForumAnswer> $answers
     * @return array{votes: array<string, ForumReactionType>, bookmarks: array<string, bool>} */
    private function fetchViewerReactions(?string $viewerId, ForumPost $post, Collection $answers): array
    {
        if ($viewerId === null) {
            return ['votes' => [], 'bookmarks' => []];
        }

        $answerIds = array_values(array_map('intval', $answers->pluck('id')->all()));
        $commentIds = $this->collectCommentIds($post, $answers);
        $rows = ForumReaction::query()->where('user_id', $viewerId)
            ->where(function (Builder $sub) use ($post, $answerIds, $commentIds): void {
                $sub->where(fn (Builder $q) => $q->where('reactable_type', 'post')->where('reactable_id', $post->id));
                $this->orWhereReactionTarget($sub, 'answer', $answerIds);
                $this->orWhereReactionTarget($sub, 'comment', $commentIds);
            })->get();

        return $this->indexReactions($rows);
    }

    /** @param Collection<int, ForumAnswer> $answers
     * @return list<int> */
    private function collectCommentIds(ForumPost $post, Collection $answers): array
    {
        $ids = $post->comments->pluck('id')->all();
        foreach ($answers as $answer) {
            $ids = array_merge($ids, $answer->comments->pluck('id')->all());
        }

        return array_values(array_map('intval', $ids));
    }

    /** @param Builder<ForumReaction> $sub
     * @param list<int> $ids */
    private function orWhereReactionTarget(Builder $sub, string $type, array $ids): void
    {
        if ($ids !== []) {
            $sub->orWhere(fn (Builder $q) => $q->where('reactable_type', $type)->whereIn('reactable_id', $ids));
        }
    }

    /** @param Collection<int, ForumReaction> $rows
     * @return array{votes: array<string, ForumReactionType>, bookmarks: array<string, bool>} */
    private function indexReactions(Collection $rows): array
    {
        $votes = [];
        $bookmarks = [];
        foreach ($rows as $reaction) {
            $key = "{$reaction->reactable_type}:{$reaction->reactable_id}";
            if ($reaction->scope === 'bookmark') {
                $bookmarks[$key] = true;
            } else {
                $votes[$key] = $reaction->type;
            }
        }

        return ['votes' => $votes, 'bookmarks' => $bookmarks];
    }

    /** @param array<string, ForumAuthorData> $authors
     * @param array{votes: array<string, ForumReactionType>, bookmarks: array<string, bool>} $reactions */
    private function buildQuestionData(ForumPost $post, array $authors, array $reactions): ForumPostData
    {
        return ForumPostData::fromModel(
            post: $post, bodyHtml: $this->markdown->render($post->body), author: $authors[$post->author_id] ?? null,
            comments: $this->buildCommentsData($post->comments, $authors, $reactions),
            viewerVote: $reactions['votes']["post:{$post->id}"] ?? null, viewerBookmarked: $reactions['bookmarks']["post:{$post->id}"] ?? false,
        );
    }

    /** @param array<string, ForumAuthorData> $authors
     * @param array{votes: array<string, ForumReactionType>, bookmarks: array<string, bool>} $reactions */
    private function buildAnswerData(ForumAnswer $answer, ?int $bestAnswerId, array $authors, array $reactions): ForumAnswerData
    {
        return ForumAnswerData::fromModel(
            answer: $answer, isBestAnswer: $answer->id === $bestAnswerId, bodyHtml: $this->markdown->render($answer->body),
            author: $authors[$answer->author_id] ?? null, comments: $this->buildCommentsData($answer->comments, $authors, $reactions),
            viewerVote: $reactions['votes']["answer:{$answer->id}"] ?? null, viewerBookmarked: $reactions['bookmarks']["answer:{$answer->id}"] ?? false,
        );
    }

    /** @param Collection<int, ForumComment> $comments
     * @param array<string, ForumAuthorData> $authors
     * @param array{votes: array<string, ForumReactionType>, bookmarks: array<string, bool>} $reactions
     * @return array<int, ForumCommentData> */
    private function buildCommentsData(Collection $comments, array $authors, array $reactions): array
    {
        return $comments->map(fn (ForumComment $comment): ForumCommentData => ForumCommentData::fromModel(
            comment: $comment, bodyHtml: $this->markdown->renderInline($comment->body), author: $authors[$comment->author_id] ?? null,
            viewerVote: $reactions['votes']["comment:{$comment->id}"] ?? null, viewerBookmarked: $reactions['bookmarks']["comment:{$comment->id}"] ?? false,
        ))->all();
    }
}
