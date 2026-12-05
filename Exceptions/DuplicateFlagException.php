<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

final class DuplicateFlagException extends ForumException
{
    public static function alreadyFlagged(): self
    {
        return new self('You have already flagged this content.');
    }
}
