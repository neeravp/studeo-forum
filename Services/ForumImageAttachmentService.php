<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Illuminate\Database\Eloquent\Collection;
use Studeo\Forum\Models\ForumImage;

final class ForumImageAttachmentService
{
    /**
     * Attach uploader's unattached draft images referenced in body and detach any removed images.
     */
    public function syncForTarget(string $type, int $id, string $body, string $uploaderId): void
    {
        $this->detachRemovedImages($type, $id, $body);
        $this->attachMatchingDraftImages($type, $id, $body, $uploaderId);
    }

    private function detachRemovedImages(string $type, int $id, string $body): void
    {
        $attached = ForumImage::query()->attachedTo($type, $id)->get(['id', 'directory']);
        $detachIds = $this->unreferencedImageIds($attached, $body);

        if ($detachIds === []) {
            return;
        }

        ForumImage::query()
            ->whereIn('id', $detachIds)
            ->update([
                'imageable_type' => null,
                'imageable_id' => null,
                'updated_at' => now(),
            ]);
    }

    private function attachMatchingDraftImages(string $type, int $id, string $body, string $uploaderId): void
    {
        if (! $this->mayContainImagePath($body)) {
            return;
        }

        $drafts = ForumImage::query()->where('user_id', $uploaderId)->unattached()->get(['id', 'directory']);
        $attachIds = $this->referencedImageIds($drafts, $body);

        if ($attachIds === []) {
            return;
        }

        ForumImage::query()
            ->whereIn('id', $attachIds)
            ->update([
                'imageable_type' => $type,
                'imageable_id' => $id,
                'updated_at' => now(),
            ]);
    }

    private function mayContainImagePath(string $body): bool
    {
        return $body !== '' && str_contains($body, '/');
    }

    /**
     * @param  Collection<int, ForumImage>  $images
     * @return list<int>
     */
    private function unreferencedImageIds(Collection $images, string $body): array
    {
        return array_values(array_map(
            static fn (ForumImage $image): int => $image->id,
            $images->filter(static fn (ForumImage $image): bool => ! str_contains($body, $image->directory))->all(),
        ));
    }

    /**
     * @param  Collection<int, ForumImage>  $images
     * @return list<int>
     */
    private function referencedImageIds(Collection $images, string $body): array
    {
        return array_values(array_map(
            static fn (ForumImage $image): int => $image->id,
            $images->filter(static fn (ForumImage $image): bool => str_contains($body, $image->directory))->all(),
        ));
    }
}
