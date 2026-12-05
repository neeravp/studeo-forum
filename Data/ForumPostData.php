<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Support\OutputData;

final readonly class ForumPostData extends OutputData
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
        ForumPost $post,
        string $bodyHtml = '',
        ?ForumAuthorData $author = null,
        ?array $comments = null,
        ?ForumReactionType $viewerVote = null,
        bool $viewerBookmarked = false,
    ): self {
        return new self(
            thread_id: $post->thread_id,
            author_id: $post->author_id,
            body: $post->body,
            id: $post->id,
            status: $post->status ?? ForumPostStatus::Active,
            likes_count: (int) ($post->likes_count ?? 0),
            dislikes_count: (int) ($post->dislikes_count ?? 0),
            bookmarks_count: (int) ($post->bookmarks_count ?? 0),
            comments_count: (int) ($post->comments_count ?? 0),
            approved_at: $post->approved_at,
            created_at: $post->created_at,
            comments: self::resolveComments($post, $comments),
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
    private static function resolveComments(ForumPost $post, ?array $comments): array
    {
        if ($comments !== null) {
            return $comments;
        }

        if (! $post->relationLoaded('comments')) {
            return [];
        }

        return $post->comments
            ->map(fn ($comment): ForumCommentData => ForumCommentData::fromModel($comment))
            ->all();
    }
}
