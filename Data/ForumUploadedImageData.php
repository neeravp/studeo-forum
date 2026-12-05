<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Models\ForumImage;
use Studeo\Forum\Support\OutputData;

final readonly class ForumUploadedImageData extends OutputData
{
    public function __construct(
        public int $id,
        public string $directory,
        public string $url,
        public string $srcset,
        public int $width,
        public int $height,
        public string $preset,
    ) {}

    public static function fromModel(ForumImage $image, string $url, string $srcset): self
    {
        return new self(
            id: $image->id,
            directory: $image->directory,
            url: $url,
            srcset: $srcset,
            width: $image->width,
            height: $image->height,
            preset: $image->preset,
        );
    }
}
