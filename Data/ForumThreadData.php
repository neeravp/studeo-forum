<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use InvalidArgumentException;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Support\OutputData;

final readonly class ForumThreadData extends OutputData
{
    /**
     * @param  array<int, string>  $tags
     */
    public function __construct(
        public int $channel_id,
        public string $author_id,
        public string $title,
        public string $body,
        public ?int $id = null,
        public ?string $slug = null,
        public array $tags = [],
        public bool $is_pinned = false,
        public bool $is_locked = false,
        public ?int $best_answer_id = null,
        public int $likes_count = 0,
        public int $dislikes_count = 0,
        public int $bookmarks_count = 0,
        public int $answers_count = 0,
        public int $views_count = 0,
        public Carbon|string|null $created_at = null,
        public ?string $channel_name = null,
        public string $body_html = '',
        public ?ForumAuthorData $author = null,
        public bool $is_enabled = true,
    ) {}

    public static function fromModel(
        ForumThread $thread,
        string $bodyHtml = '',
        ?ForumAuthorData $author = null,
        ?ForumPost $post = null,
    ): self {
        $rootPost = self::resolveRootPost($thread, $post);

        return new self(
            channel_id: $thread->channel_id,
            author_id: $rootPost->author_id,
            title: $thread->title,
            body: $rootPost->body,
            id: $thread->id,
            slug: $thread->slug,
            tags: $thread->relationLoaded('tags') ? $thread->tags->pluck('name')->all() : [],
            is_pinned: (bool) ($thread->is_pinned ?? false),
            is_locked: (bool) ($thread->is_locked ?? false),
            best_answer_id: $thread->best_answer_id,
            likes_count: (int) ($rootPost->likes_count ?? 0),
            dislikes_count: (int) ($rootPost->dislikes_count ?? 0),
            bookmarks_count: (int) ($rootPost->bookmarks_count ?? 0),
            answers_count: (int) ($thread->answers_count ?? 0),
            views_count: (int) ($thread->views_count ?? 0),
            created_at: $thread->created_at,
            channel_name: $thread->relationLoaded('channel') ? $thread->channel?->name : null,
            body_html: $bodyHtml,
            author: $author,
            is_enabled: (bool) ($thread->is_enabled ?? true),
        );
    }

    private static function resolveRootPost(ForumThread $thread, ?ForumPost $post): ForumPost
    {
        if ($post !== null) {
            return $post;
        }

        if (self::hasLoadedRootPost($thread)) {
            /** @var ForumPost $loaded */
            $loaded = $thread->post;

            return $loaded;
        }

        throw new InvalidArgumentException('ForumThreadData::fromModel() requires the post relation to be eager-loaded or supplied explicitly.');
    }

    private static function hasLoadedRootPost(ForumThread $thread): bool
    {
        return $thread->relationLoaded('post') && $thread->post !== null;
    }
}
