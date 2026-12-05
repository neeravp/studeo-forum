<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

final class UserSuspendedException extends ForumException
{
    public static function forReason(string $reason): self
    {
        return new self("Your account is currently suspended from participating in the forum. Reason: {$reason}");
    }
}
