<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Support\OutputData;

final readonly class ForumSlugRedirectData extends OutputData
{
    public function __construct(
        public ForumSlugEntityType $entity_type,
        public int $entity_id,
        public string $old_slug,
        public string $current_slug,
        public string $target_path,
        public int $status_code = 301,
    ) {}
}
