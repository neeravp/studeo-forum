<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Support\OutputData;

final readonly class ForumLeaderboardData extends OutputData
{
    public function __construct(
        public string $user_id,
        public int $total_points,
        public int $activity_count = 0,
        public ?ForumAuthorData $author = null,
    ) {}
}
