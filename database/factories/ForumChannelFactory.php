<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Models\ForumChannel;

/**
 * @extends Factory<ForumChannel>
 */
class ForumChannelFactory extends Factory
{
    protected $model = ForumChannel::class;

    public function definition(): array
    {
        $words = $this->faker->unique()->words(2, true);
        $name = is_string($words) ? $words : implode(' ', $words);

        return [
            'name' => ucfirst($name),
            'slug' => Str::slug($name),
            'description' => $this->faker->sentence(),
            'order' => $this->faker->numberBetween(1, 10),
            'is_pinned' => false,
            'is_enabled' => true,
        ];
    }

    public function pinned(): static
    {
        return $this->state(['is_pinned' => true]);
    }

    public function disabled(): static
    {
        return $this->state(['is_enabled' => false]);
    }
}
