<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Support\OutputData;

final readonly class ForumAnswerData extends OutputData
{
    /**
     * @param  array<int, ForumCommentData>  $comments
     */
    public function __construct(
        public int $thread_id,
        public string $author_id,
        public string $body,
        public ?int $id = null,
        public string|ForumPostStatus $status = ForumPostStatus::Active,
        public bool $is_best_answer = false,
        public int $likes_count = 0,
        public int $dislikes_count = 0,
        public int $bookmarks_count = 0,
        public int $comments_count = 0,
        public Carbon|string|null $approved_at = null,
        public Carbon|string|null $created_at = null,
        public array $comments = [],
        public string $body_html = '',
        public ?ForumAuthorData $author = null,
        public ?ForumReactionType $viewer_vote = null,
        public bool $viewer_bookmarked = false,
    ) {}

    /**
     * @param  array<int, ForumCommentData>|null  $comments
     */
    public static function fromModel(
        ForumAnswer $answer,
        bool $isBestAnswer = false,
        string $bodyHtml = '',
        ?ForumAuthorData $author = null,
        ?array $comments = null,
        ?ForumReactionType $viewerVote = null,
        bool $viewerBookmarked = false,
    ): self {
        return new self(
            thread_id: $answer->thread_id,
            author_id: $answer->author_id,
            body: $answer->body,
            id: $answer->id,
            status: $answer->status ?? ForumPostStatus::Active,
            is_best_answer: $isBestAnswer,
            likes_count: (int) ($answer->likes_count ?? 0),
            dislikes_count: (int) ($answer->dislikes_count ?? 0),
            bookmarks_count: (int) ($answer->bookmarks_count ?? 0),
            comments_count: (int) ($answer->comments_count ?? 0),
            approved_at: $answer->approved_at,
            created_at: $answer->created_at,
            comments: self::resolveComments($answer, $comments),
            body_html: $bodyHtml,
            author: $author,
            viewer_vote: $viewerVote,
            viewer_bookmarked: $viewerBookmarked,
        );
    }

    /**
     * @param  array<int, ForumCommentData>|null  $comments
     * @return array<int, ForumCommentData>
     */
    private static function resolveComments(ForumAnswer $answer, ?array $comments): array
    {
        if ($comments !== null) {
            return $comments;
        }

        if (! $answer->relationLoaded('comments')) {
            return [];
        }

        return $answer->comments
            ->map(fn ($comment): ForumCommentData => ForumCommentData::fromModel($comment))
            ->all();
    }
}
