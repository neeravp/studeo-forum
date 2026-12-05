<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Studeo\Forum\Exceptions\UserSuspendedException;
use Studeo\Forum\Models\ForumUserSuspension;

final class ForumParticipationGuard
{
    public function ensureNotSuspended(string $userId): void
    {
        $suspension = ForumUserSuspension::query()
            ->where('user_id', $userId)
            ->active()
            ->first();

        if ($suspension !== null) {
            throw UserSuspendedException::forReason($suspension->reason);
        }
    }
}
