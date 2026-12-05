<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Support\OutputData;

final readonly class ForumAuthorData extends OutputData
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $username = null,
        public ?string $avatar_url = null,
    ) {}
}
