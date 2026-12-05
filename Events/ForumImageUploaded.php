<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class ForumImageUploaded
{
    public function __construct(
        public int $imageId,
        public string $userId,
        public string $directory,
        public string $preset,
        public int $width,
        public int $height,
    ) {}
}
