<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Models\ForumReputationLedger;

/**
 * @extends Factory<ForumReputationLedger>
 */
class ForumReputationLedgerFactory extends Factory
{
    protected $model = ForumReputationLedger::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'actor_id' => null,
            'points' => $this->faker->randomElement([20, 15, 25, 5, -2]),
            'action' => $this->faker->randomElement(['thread_created', 'answer_posted', 'best_answer_marked', 'like_received']),
            'reference_type' => 'thread',
            'reference_id' => $this->faker->numberBetween(1, 100),
            'created_at' => now(),
        ];
    }
}
