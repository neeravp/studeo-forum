<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Support\OutputData;

final readonly class ForumCommentData extends OutputData
{
    public function __construct(
        public int $post_id,
        public string $author_id,
        public string $body,
        public ?int $id = null,
        public ?int $answer_id = null,
        public string|ForumPostStatus $status = ForumPostStatus::Active,
        public int $likes_count = 0,
        public int $dislikes_count = 0,
        public int $bookmarks_count = 0,
        public Carbon|string|null $created_at = null,
        public string $body_html = '',
        public ?ForumAuthorData $author = null,
        public ?ForumReactionType $viewer_vote = null,
        public bool $viewer_bookmarked = false,
    ) {}

    public static function fromModel(
        ForumComment $comment,
        string $bodyHtml = '',
        ?ForumAuthorData $author = null,
        ?ForumReactionType $viewerVote = null,
        bool $viewerBookmarked = false,
    ): self {
        return new self(
            post_id: $comment->post_id,
            author_id: $comment->author_id,
            body: $comment->body,
            id: $comment->id,
            answer_id: $comment->answer_id,
            status: $comment->status ?? ForumPostStatus::Active,
            likes_count: (int) ($comment->likes_count ?? 0),
            dislikes_count: (int) ($comment->dislikes_count ?? 0),
            bookmarks_count: (int) ($comment->bookmarks_count ?? 0),
            created_at: $comment->created_at,
            body_html: $bodyHtml,
            author: $author,
            viewer_vote: $viewerVote,
            viewer_bookmarked: $viewerBookmarked,
        );
    }
}
