<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumThread;

/**
 * @extends Factory<ForumAnswer>
 */
class ForumAnswerFactory extends Factory
{
    protected $model = ForumAnswer::class;

    public function definition(): array
    {
        return [
            'thread_id' => ForumThread::factory(),
            'author_id' => Str::uuid()->toString(),
            'body' => $this->faker->paragraphs(2, true),
            'status' => ForumPostStatus::Active,
            'likes_count' => 0,
            'dislikes_count' => 0,
            'bookmarks_count' => 0,
            'comments_count' => 0,
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state([
            'status' => ForumPostStatus::PendingModeration,
            'approved_at' => null,
        ]);
    }

    public function flagged(): static
    {
        return $this->state([
            'status' => ForumPostStatus::Flagged,
            'approved_at' => null,
        ]);
    }
}
