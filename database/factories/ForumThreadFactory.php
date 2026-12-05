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
 * @extends Factory<ForumThread>
 */
class ForumThreadFactory extends Factory
{
    protected $model = ForumThread::class;

    public function configure(): static
    {
        return $this->afterCreating(function (ForumThread $thread): void {
            ForumPost::query()->create([
                'thread_id' => $thread->id,
                'author_id' => Str::uuid()->toString(),
                'body' => $this->faker->paragraphs(2, true),
                'status' => ForumPostStatus::Active,
                'approved_at' => now(),
            ]);
        });
    }

    public function definition(): array
    {
        $title = $this->faker->sentence(6);

        return [
            'channel_id' => ForumChannel::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::random(5),
            'is_pinned' => false,
            'is_locked' => false,
            'is_enabled' => true,
            'views_count' => $this->faker->numberBetween(0, 100),
            'answers_count' => 0,
            'best_answer_id' => null,
        ];
    }

    public function pinned(): static
    {
        return $this->state(['is_pinned' => true]);
    }

    public function locked(): static
    {
        return $this->state(['is_locked' => true]);
    }

    public function disabled(): static
    {
        return $this->state(['is_enabled' => false]);
    }
}
