<?php

declare(strict_types=1);

namespace Studeo\Forum\Enums;

enum ForumSlugEntityType: string
{
    case Channel = 'channel';
    case Tag = 'tag';
    case Thread = 'thread';
}
