<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Models\ForumImage;
use Studeo\Forum\Support\PublicAction;
use Studeo\Images\Images;

#[PublicAction('Prunes unattached uploaded forum images past the configured orphan TTL.')]
final class PruneOrphanedForumImagesAction
{
    public function __construct(
        private readonly Images $images,
    ) {}

    public function __invoke(?int $olderThanHours = null): int
    {
        $cutoff = now()->subHours(max(1, $olderThanHours ?? $this->configuredTtlHours()));

        return DB::transaction(function () use ($cutoff): int {
            $stale = $this->findStaleUnattachedImages($cutoff);

            if ($stale->isEmpty()) {
                return 0;
            }

            $stored = $this->extractStoredTargets($stale);
            $this->deleteRecords($stale);
            DB::afterCommit(fn () => $this->deleteStoredImages($stored));

            return count($stored);
        });
    }

    private function configuredTtlHours(): int
    {
        $configured = config('forum.images.orphan_ttl_hours', 24);

        return is_numeric($configured) ? (int) $configured : 24;
    }

    /**
     * @return Collection<int, ForumImage>
     */
    private function findStaleUnattachedImages(mixed $cutoff): Collection
    {
        return ForumImage::query()
            ->unattached()
            ->where('updated_at', '<=', $cutoff)
            ->get(['id', 'directory', 'preset']);
    }

    /**
     * @param  Collection<int, ForumImage>  $stale
     * @return list<array{directory: string, preset: string}>
     */
    private function extractStoredTargets(Collection $stale): array
    {
        return array_values($stale
            ->map(static fn (ForumImage $image): array => ['directory' => $image->directory, 'preset' => $image->preset])
            ->all());
    }

    /**
     * @param  Collection<int, ForumImage>  $stale
     */
    private function deleteRecords(Collection $stale): void
    {
        $ids = $stale->pluck('id')->all();

        ForumImage::query()->whereIn('id', $ids)->delete();
    }

    /**
     * @param  list<array{directory: string, preset: string}>  $stored
     */
    private function deleteStoredImages(array $stored): void
    {
        foreach ($stored as $entry) {
            $this->images->delete($entry['directory'], $entry['preset']);
        }
    }
}
