<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;

final class NullForumAuthorResolver implements ForumAuthorContract
{
    public function resolveAuthor(string $authorId): ?ForumAuthorData
    {
        return null;
    }

    /**
     * @param  list<string>  $authorIds
     * @return array<string, ForumAuthorData>
     */
    public function resolveAuthors(array $authorIds): array
    {
        return [];
    }
}
