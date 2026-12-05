<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Support\OutputData;

final readonly class ForumThreadDetailData extends OutputData
{
    /**
     * @param  array<int, string>  $tags
     * @param  array<int, ForumAnswerData>  $answers
     */
    public function __construct(
        public int $id,
        public int $channel_id,
        public string $channel_name,
        public string $channel_slug,
        public string $title,
        public string $slug,
        public array $tags,
        public bool $is_pinned,
        public bool $is_locked,
        public bool $is_enabled,
        public ?int $best_answer_id,
        public int $answers_count,
        public int $views_count,
        public Carbon|string|null $created_at,
        public ForumPostData $question,
        public array $answers = [],
    ) {}

    /**
     * @param  array<int, ForumAnswerData>  $answers
     */
    public static function fromModel(
        ForumThread $thread,
        ForumPostData $question,
        array $answers,
        int|false|null $bestAnswerId = false,
    ): self {
        return new self(
            id: $thread->id,
            channel_id: $thread->channel_id,
            channel_name: $thread->channel->name,
            channel_slug: $thread->channel->slug,
            title: $thread->title,
            slug: $thread->slug,
            tags: $thread->tags->pluck('name')->all(),
            is_pinned: $thread->is_pinned,
            is_locked: $thread->is_locked,
            is_enabled: $thread->is_enabled,
            best_answer_id: $bestAnswerId === false ? $thread->best_answer_id : $bestAnswerId,
            answers_count: $thread->answers_count,
            views_count: $thread->views_count,
            created_at: $thread->created_at,
            question: $question,
            answers: $answers,
        );
    }
}
