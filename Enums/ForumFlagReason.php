<?php

declare(strict_types=1);

namespace Studeo\Forum\Enums;

enum ForumFlagReason: string
{
    case Spam = 'spam';
    case Inappropriate = 'inappropriate';
    case Harassment = 'harassment';
    case OffTopic = 'off_topic';

    public function label(): string
    {
        return match ($this) {
            self::Spam => 'Spam or Advertising',
            self::Inappropriate => 'Inappropriate Content',
            self::Harassment => 'Harassment or Abuse',
            self::OffTopic => 'Off-Topic Discussion',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Spam->value => self::Spam->label(),
            self::Inappropriate->value => self::Inappropriate->label(),
            self::Harassment->value => self::Harassment->label(),
            self::OffTopic->value => self::OffTopic->label(),
        ];
    }
}
