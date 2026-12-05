<?php

declare(strict_types=1);

namespace Studeo\Forum\Enums;

enum ForumReactionType: string
{
    case Like = 'like';
    case Dislike = 'dislike';
    case Bookmark = 'bookmark';

    public function scope(): string
    {
        return match ($this) {
            self::Like, self::Dislike => 'vote',
            self::Bookmark => 'bookmark',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Like => 'Like',
            self::Dislike => 'Dislike',
            self::Bookmark => 'Bookmark',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Like->value => self::Like->label(),
            self::Dislike->value => self::Dislike->label(),
            self::Bookmark->value => self::Bookmark->label(),
        ];
    }
}
