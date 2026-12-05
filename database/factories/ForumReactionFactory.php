<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumReaction;

/**
 * @extends Factory<ForumReaction>
 */
class ForumReactionFactory extends Factory
{
    protected $model = ForumReaction::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'reactable_type' => 'post',
            'reactable_id' => $this->faker->numberBetween(1, 100),
            'scope' => 'vote',
            'type' => ForumReactionType::Like,
            'created_at' => now(),
        ];
    }

    public function bookmark(): static
    {
        return $this->state([
            'scope' => 'bookmark',
            'type' => ForumReactionType::Bookmark,
        ]);
    }
}
