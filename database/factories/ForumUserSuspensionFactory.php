<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Models\ForumUserSuspension;

/**
 * @extends Factory<ForumUserSuspension>
 */
class ForumUserSuspensionFactory extends Factory
{
    protected $model = ForumUserSuspension::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'reason' => $this->faker->sentence(),
            'suspended_until' => now()->addDays(7),
        ];
    }

    public function permanent(): static
    {
        return $this->state(['suspended_until' => null]);
    }
}
