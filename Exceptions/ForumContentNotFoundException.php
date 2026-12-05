<?php

declare(strict_types=1);

namespace Studeo\Forum\Exceptions;

final class ForumContentNotFoundException extends ForumException
{
    public static function channel(): self
    {
        return new self('Forum channel not found.');
    }

    public static function thread(): self
    {
        return new self('Forum thread not found.');
    }

    public static function post(): self
    {
        return new self('Forum post not found.');
    }

    public static function answer(): self
    {
        return new self('Forum answer not found.');
    }

    public static function comment(): self
    {
        return new self('Forum comment not found.');
    }

    public static function reactable(string $type, int $id): self
    {
        return new self("Reactable target {$type} #{$id} not found.");
    }

    public static function flaggable(string $type, int $id): self
    {
        return new self("Flaggable target {$type} #{$id} not found.");
    }
}
