<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Carbon\Carbon;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Support\OutputData;

final readonly class ForumModerationFlagData extends OutputData
{
    public function __construct(
        public int $id,
        public string $user_id,
        public ForumFlagReason $reason,
        public ?string $notes = null,
        public Carbon|string|null $created_at = null,
    ) {}

    public static function fromModel(ForumFlag $flag): self
    {
        return new self(
            id: $flag->id,
            user_id: $flag->user_id,
            reason: $flag->reason,
            notes: $flag->notes,
            created_at: $flag->created_at,
        );
    }
}
