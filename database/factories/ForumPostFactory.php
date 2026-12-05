<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;

/**
 * @extends Factory<ForumPost>
 */
class ForumPostFactory extends Factory
{
    protected $model = ForumPost::class;

    public function definition(): array
    {
        return [
            'thread_id' => function (): int {
                $channel = ForumChannel::factory()->create();
                $title = $this->faker->sentence(6);

                return ForumThread::query()->create([
                    'channel_id' => $channel->id,
                    'title' => $title,
                    'slug' => Str::slug($title).'-'.Str::random(5),
                ])->id;
            },
            'author_id' => Str::uuid()->toString(),
            'body' => $this->faker->paragraphs(2, true),
            'status' => ForumPostStatus::Active,
            'likes_count' => $this->faker->numberBetween(0, 20),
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
