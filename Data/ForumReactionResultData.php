<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Support\OutputData;

final readonly class ForumReactionResultData extends OutputData
{
    public function __construct(
        public string $action,
        public ?ForumReaction $reaction = null,
    ) {}
}
