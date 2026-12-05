<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

final class ThreadLockedException extends ForumException
{
    public static function forThreads(): self
    {
        return new self('This thread is locked and cannot be edited.');
    }

    public static function forAnswers(): self
    {
        return new self('This thread is locked and does not accept new answers.');
    }

    public static function forComments(): self
    {
        return new self('This thread is locked and does not accept new comments.');
    }
}
