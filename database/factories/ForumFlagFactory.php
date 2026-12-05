<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Models\ForumFlag;

/**
 * @extends Factory<ForumFlag>
 */
class ForumFlagFactory extends Factory
{
    protected $model = ForumFlag::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'flaggable_type' => 'post',
            'flaggable_id' => $this->faker->numberBetween(1, 100),
            'reason' => ForumFlagReason::Spam,
            'notes' => $this->faker->sentence(),
            'resolved_at' => null,
            'created_at' => now(),
        ];
    }
}
