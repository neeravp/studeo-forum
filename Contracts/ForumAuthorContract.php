<?php

declare(strict_types=1);

namespace Studeo\Forum\Contracts;

use Studeo\Forum\Data\ForumAuthorData;

interface ForumAuthorContract
{
    /**
     * Resolve non-PII author metadata by ID.
     */
    public function resolveAuthor(string $authorId): ?ForumAuthorData;

    /**
     * Batch-resolve non-PII author metadata keyed by author ID.
     *
     * @param  list<string>  $authorIds
     * @return array<string, ForumAuthorData>
     */
    public function resolveAuthors(array $authorIds): array;
}
