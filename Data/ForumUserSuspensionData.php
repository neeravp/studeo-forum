<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Models\ForumUserSuspension;
use Studeo\Forum\Support\OutputData;

final readonly class ForumUserSuspensionData extends OutputData
{
    public function __construct(
        public int $id,
        public string $user_id,
        public string $reason,
        public Carbon|string|null $suspended_until = null,
        public Carbon|string|null $created_at = null,
        public ?ForumAuthorData $user = null,
    ) {}

    public static function fromModel(ForumUserSuspension $suspension, ?ForumAuthorData $user = null): self
    {
        return new self(
            id: $suspension->id,
            user_id: $suspension->user_id,
            reason: $suspension->reason,
            suspended_until: $suspension->suspended_until,
            created_at: $suspension->created_at,
            user: $user,
        );
    }
}
