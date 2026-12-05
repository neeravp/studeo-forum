<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;

/**
 * @extends Factory<ForumComment>
 */
class ForumCommentFactory extends Factory
{
    protected $model = ForumComment::class;

    public function definition(): array
    {
        return [
            'post_id' => ForumPost::factory(),
            'answer_id' => null,
            'author_id' => Str::uuid()->toString(),
            'body' => $this->faker->paragraph(),
            'status' => ForumPostStatus::Active,
            'likes_count' => 0,
            'dislikes_count' => 0,
            'bookmarks_count' => 0,
            'approved_at' => now(),
        ];
    }

    public function forAnswer(ForumAnswer $answer): static
    {
        return $this->state(['answer_id' => $answer->id]);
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
