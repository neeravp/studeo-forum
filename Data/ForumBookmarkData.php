<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Support\OutputData;

final readonly class ForumBookmarkData extends OutputData
{
    public function __construct(
        public int $reaction_id,
        public string $reactable_type,
        public int $reactable_id,
        public int $thread_id,
        public string $thread_title,
        public string $thread_slug,
        public string $author_id,
        public string $body,
        public string $body_html,
        public Carbon|string|null $bookmarked_at = null,
        public ?ForumAuthorData $author = null,
    ) {}

    public static function fromTarget(
        ForumReaction $reaction,
        ForumPost|ForumAnswer|ForumComment $target,
        string $bodyHtml,
        ?ForumAuthorData $author,
    ): self {
        return match (true) {
            $target instanceof ForumPost => self::fromPost($reaction, $target, $bodyHtml, $author),
            $target instanceof ForumAnswer => self::fromAnswer($reaction, $target, $bodyHtml, $author),
            $target instanceof ForumComment => self::fromComment($reaction, $target, $bodyHtml, $author),
        };
    }

    public static function fromPost(
        ForumReaction $reaction,
        ForumPost $post,
        string $bodyHtml,
        ?ForumAuthorData $author,
    ): self {
        return new self(
            reaction_id: $reaction->id,
            reactable_type: 'post',
            reactable_id: $post->id,
            thread_id: $post->thread_id,
            thread_title: $post->thread->title,
            thread_slug: $post->thread->slug,
            author_id: $post->author_id,
            body: $post->body,
            body_html: $bodyHtml,
            bookmarked_at: $reaction->created_at,
            author: $author,
        );
    }

    public static function fromAnswer(
        ForumReaction $reaction,
        ForumAnswer $answer,
        string $bodyHtml,
        ?ForumAuthorData $author,
    ): self {
        return new self(
            reaction_id: $reaction->id,
            reactable_type: 'answer',
            reactable_id: $answer->id,
            thread_id: $answer->thread_id,
            thread_title: $answer->thread->title,
            thread_slug: $answer->thread->slug,
            author_id: $answer->author_id,
            body: $answer->body,
            body_html: $bodyHtml,
            bookmarked_at: $reaction->created_at,
            author: $author,
        );
    }

    public static function fromComment(
        ForumReaction $reaction,
        ForumComment $comment,
        string $bodyHtml,
        ?ForumAuthorData $author,
    ): self {
        return new self(
            reaction_id: $reaction->id,
            reactable_type: 'comment',
            reactable_id: $comment->id,
            thread_id: $comment->post->thread_id,
            thread_title: $comment->post->thread->title,
            thread_slug: $comment->post->thread->slug,
            author_id: $comment->author_id,
            body: $comment->body,
            body_html: $bodyHtml,
            bookmarked_at: $reaction->created_at,
            author: $author,
        );
    }
}
