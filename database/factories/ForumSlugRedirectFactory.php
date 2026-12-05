<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Models\ForumSlugRedirect;

/**
 * @extends Factory<ForumSlugRedirect>
 */
class ForumSlugRedirectFactory extends Factory
{
    protected $model = ForumSlugRedirect::class;

    public function definition(): array
    {
        $words = $this->faker->unique()->words(3, true);
        $slugSource = is_string($words) ? $words : implode(' ', $words);

        return [
            'entity_type' => ForumSlugEntityType::Thread->value,
            'entity_id' => 1,
            'old_slug' => Str::slug($slugSource).'-'.Str::lower(Str::random(4)),
        ];
    }
}
