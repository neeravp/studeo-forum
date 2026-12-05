<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

final class InvalidCommentTargetException extends ForumException
{
    public static function targetRequired(): self
    {
        return new self('A target post or answer is required for forum comments.');
    }

    public static function answerPostMismatch(): self
    {
        return new self('Selected answer does not belong to the target post.');
    }
}
