<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Support\OutputData;

final readonly class ForumModerationItemData extends OutputData
{
    /**
     * @param  array<int, ForumModerationFlagData>  $flags
     */
    public function __construct(
        public string $content_type,
        public int $content_id,
        public int $thread_id,
        public string $author_id,
        public string $body,
        public string $body_html,
        public ForumPostStatus $status,
        public int $unresolved_flags_count,
        public array $flags = [],
        public ?string $thread_title = null,
        public ?string $thread_slug = null,
        public Carbon|string|null $created_at = null,
        public ?ForumAuthorData $author = null,
    ) {}

    /**
     * @param  array<int, ForumModerationFlagData>  $flags
     */
    public static function fromTarget(
        ForumPost|ForumAnswer|ForumComment $target,
        string $bodyHtml,
        array $flags,
        ?ForumAuthorData $author,
    ): self {
        return match (true) {
            $target instanceof ForumPost => self::fromPost($target, $bodyHtml, $flags, $author),
            $target instanceof ForumAnswer => self::fromAnswer($target, $bodyHtml, $flags, $author),
            $target instanceof ForumComment => self::fromComment($target, $bodyHtml, $flags, $author),
        };
    }

    /**
     * @param  array<int, ForumModerationFlagData>  $flags
     */
    public static function fromPost(
        ForumPost $post,
        string $bodyHtml,
        array $flags,
        ?ForumAuthorData $author,
    ): self {
        return new self(
            content_type: 'post',
            content_id: $post->id,
            thread_id: $post->thread_id,
            author_id: $post->author_id,
            body: $post->body,
            body_html: $bodyHtml,
            status: $post->status,
            unresolved_flags_count: count($flags),
            flags: $flags,
            thread_title: $post->thread->title,
            thread_slug: $post->thread->slug,
            created_at: $post->created_at,
            author: $author,
        );
    }

    /**
     * @param  array<int, ForumModerationFlagData>  $flags
     */
    public static function fromAnswer(
        ForumAnswer $answer,
        string $bodyHtml,
        array $flags,
        ?ForumAuthorData $author,
    ): self {
        return new self(
            content_type: 'answer',
            content_id: $answer->id,
            thread_id: $answer->thread_id,
            author_id: $answer->author_id,
            body: $answer->body,
            body_html: $bodyHtml,
            status: $answer->status,
            unresolved_flags_count: count($flags),
            flags: $flags,
            thread_title: $answer->thread->title,
            thread_slug: $answer->thread->slug,
            created_at: $answer->created_at,
            author: $author,
        );
    }

    /**
     * @param  array<int, ForumModerationFlagData>  $flags
     */
    public static function fromComment(
        ForumComment $comment,
        string $bodyHtml,
        array $flags,
        ?ForumAuthorData $author,
    ): self {
        return new self(
            content_type: 'comment',
            content_id: $comment->id,
            thread_id: $comment->post->thread_id,
            author_id: $comment->author_id,
            body: $comment->body,
            body_html: $bodyHtml,
            status: $comment->status,
            unresolved_flags_count: count($flags),
            flags: $flags,
            thread_title: $comment->post->thread->title,
            thread_slug: $comment->post->thread->slug,
            created_at: $comment->created_at,
            author: $author,
        );
    }
}
