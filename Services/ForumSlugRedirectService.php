<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Models\ForumSlugRedirect;

final class ForumSlugRedirectService
{
    public function recordSlugChange(
        ForumSlugEntityType $entityType,
        int $entityId,
        ?string $previousSlug,
        string $currentSlug,
    ): void {
        $this->deleteStaleForSlug($entityType, $currentSlug);

        if (! $this->shouldRecordRedirect($previousSlug, $currentSlug)) {
            return;
        }

        ForumSlugRedirect::query()->updateOrCreate(
            [
                'entity_type' => $entityType->value,
                'old_slug' => (string) $previousSlug,
            ],
            [
                'entity_id' => $entityId,
            ],
        );
    }

    public function forgetForEntity(ForumSlugEntityType $entityType, int $entityId): void
    {
        ForumSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->where('entity_id', $entityId)
            ->delete();
    }

    /**
     * @param  list<int>  $entityIds
     */
    public function forgetForEntities(ForumSlugEntityType $entityType, array $entityIds): void
    {
        if ($entityIds === []) {
            return;
        }

        ForumSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->whereIn('entity_id', $entityIds)
            ->delete();
    }

    private function deleteStaleForSlug(ForumSlugEntityType $entityType, string $slug): void
    {
        ForumSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->where('old_slug', $slug)
            ->delete();
    }

    private function shouldRecordRedirect(?string $previousSlug, string $currentSlug): bool
    {
        return $previousSlug !== null && trim($previousSlug) !== '' && $previousSlug !== $currentSlug;
    }
}
