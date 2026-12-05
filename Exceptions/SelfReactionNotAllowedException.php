<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

final class SelfReactionNotAllowedException extends ForumException
{
    public static function forVote(): self
    {
        return new self('You cannot vote or react to your own content.');
    }
}
