<?php

declare(strict_types=1);

namespace Studeo\Forum\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Forum\Models\ForumImage;

/**
 * @extends Factory<ForumImage>
 */
class ForumImageFactory extends Factory
{
    protected $model = ForumImage::class;

    public function definition(): array
    {
        $ulid = strtolower((string) Str::ulid());

        return [
            'user_id' => Str::uuid()->toString(),
            'disk' => 'public',
            'directory' => "images/{$ulid}-120",
            'preset' => 'image',
            'width' => 120,
            'height' => 90,
            'imageable_type' => null,
            'imageable_id' => null,
        ];
    }
}
