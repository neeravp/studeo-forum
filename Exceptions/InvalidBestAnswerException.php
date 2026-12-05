<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

final class InvalidBestAnswerException extends ForumException
{
    public static function notThreadAuthor(): self
    {
        return new self('Only the thread author can mark the best answer.');
    }

    public static function notThreadAuthorToUnmark(): self
    {
        return new self('Only the thread author can unmark the best answer.');
    }

    public static function answerDoesNotBelongToThread(): self
    {
        return new self('Selected answer does not belong to this thread.');
    }

    public static function answerNotActive(): self
    {
        return new self('Only active answers can be marked as the best answer.');
    }
}
