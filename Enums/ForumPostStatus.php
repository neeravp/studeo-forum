<?php

declare(strict_types=1);

namespace Studeo\Forum\Enums;

enum ForumPostStatus: string
{
    case Active = 'active';
    case PendingModeration = 'pending_moderation';
    case Flagged = 'flagged';
    case Spam = 'spam';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::PendingModeration => 'Pending Moderation',
            self::Flagged => 'Flagged',
            self::Spam => 'Spam',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Active->value => self::Active->label(),
            self::PendingModeration->value => self::PendingModeration->label(),
            self::Flagged->value => self::Flagged->label(),
            self::Spam->value => self::Spam->label(),
        ];
    }
}
