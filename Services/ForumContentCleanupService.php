<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumImage;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Models\ForumThread;
use Studeo\Images\Images;

final class ForumContentCleanupService
{
    public function __construct(
        private readonly Images $images,
    ) {}

    /**
     * @return array{posts: list<int>, answers: list<int>, comments: list<int>}
     */
    public function snapshotForChannel(ForumChannel $channel): array
    {
        $threadIds = $this->intList($channel->threads()->pluck('id')->all());

        if ($threadIds === []) {
            return $this->emptySnapshot();
        }

        $postIds = $this->intList(ForumPost::query()->whereIn('thread_id', $threadIds)->pluck('id')->all());
        $answerIds = $this->intList(ForumAnswer::query()->whereIn('thread_id', $threadIds)->pluck('id')->all());
        $commentIds = $this->commentIdsForPosts($postIds);

        return ['posts' => $postIds, 'answers' => $answerIds, 'comments' => $commentIds];
    }

    /**
     * @return array{posts: list<int>, answers: list<int>, comments: list<int>}
     */
    public function snapshotForThread(ForumThread $thread): array
    {
        $postIds = $this->intList($thread->post()->pluck('id')->all());
        $answerIds = $this->intList($thread->answers()->pluck('id')->all());
        $commentIds = $this->commentIdsForPosts($postIds);

        return ['posts' => $postIds, 'answers' => $answerIds, 'comments' => $commentIds];
    }

    /**
     * @return array{posts: list<int>, answers: list<int>, comments: list<int>}
     */
    public function snapshotForAnswer(ForumAnswer $answer): array
    {
        $commentIds = $this->intList($answer->comments()->pluck('id')->all());

        return ['posts' => [], 'answers' => [$answer->id], 'comments' => $commentIds];
    }

    /**
     * @param  array{posts: list<int>, answers: list<int>, comments: list<int>}  $targets
     */
    public function purgeTargets(array $targets): void
    {
        $storedImages = $this->deleteAttachedImages($targets);
        $this->purgePolymorphicRecords($targets);
        $this->scheduleStoredImageCleanup($storedImages);
    }

    public function purgeComment(int $commentId): void
    {
        $this->purgeTargets(['posts' => [], 'answers' => [], 'comments' => [$commentId]]);
    }

    /**
     * @param  array{posts: list<int>, answers: list<int>, comments: list<int>}  $targets
     */
    private function purgePolymorphicRecords(array $targets): void
    {
        $typeMap = ['post' => $targets['posts'], 'answer' => $targets['answers'], 'comment' => $targets['comments']];

        foreach ($typeMap as $type => $ids) {
            $this->purgeByType($type, $ids);
        }
    }

    /**
     * @param  array{posts: list<int>, answers: list<int>, comments: list<int>}  $targets
     * @return list<array{directory: string, preset: string}>
     */
    private function deleteAttachedImages(array $targets): array
    {
        $postImages = $this->collectImagesForType('post', $targets['posts']);
        $answerImages = $this->collectImagesForType('answer', $targets['answers']);
        $ids = array_values(array_merge($postImages['ids'], $answerImages['ids']));

        if ($ids !== []) {
            ForumImage::query()->whereIn('id', $ids)->delete();
        }

        return array_values(array_merge($postImages['stored'], $answerImages['stored']));
    }

    /**
     * @param  list<int>  $ids
     * @return array{ids: list<int>, stored: list<array{directory: string, preset: string}>}
     */
    private function collectImagesForType(string $type, array $ids): array
    {
        if ($ids === []) {
            return ['ids' => [], 'stored' => []];
        }

        /** @var Collection<int, ForumImage> $rows */
        $rows = ForumImage::query()
            ->where('imageable_type', $type)
            ->whereIn('imageable_id', $ids)
            ->get(['id', 'directory', 'preset']);

        return [
            'ids' => array_values($rows->pluck('id')->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all()),
            'stored' => array_values($rows->map(static fn (ForumImage $image): array => ['directory' => $image->directory, 'preset' => $image->preset])->all()),
        ];
    }

    /**
     * @param  list<array{directory: string, preset: string}>  $storedImages
     */
    private function scheduleStoredImageCleanup(array $storedImages): void
    {
        if ($storedImages === []) {
            return;
        }

        DB::afterCommit(fn () => $this->deleteStoredImages($storedImages));
    }

    /**
     * @param  list<array{directory: string, preset: string}>  $storedImages
     */
    private function deleteStoredImages(array $storedImages): void
    {
        foreach ($storedImages as $entry) {
            $this->images->delete($entry['directory'], $entry['preset']);
        }
    }

    /**
     * @param  list<int>  $postIds
     * @return list<int>
     */
    private function commentIdsForPosts(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        return $this->intList(ForumComment::query()->whereIn('post_id', $postIds)->pluck('id')->all());
    }

    /**
     * @param  list<int>  $ids
     */
    private function purgeByType(string $type, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        ForumReaction::query()->where('reactable_type', $type)->whereIn('reactable_id', $ids)->delete();
        ForumFlag::query()->where('flaggable_type', $type)->whereIn('flaggable_id', $ids)->delete();
    }

    /**
     * @return array{posts: list<int>, answers: list<int>, comments: list<int>}
     */
    private function emptySnapshot(): array
    {
        return ['posts' => [], 'answers' => [], 'comments' => []];
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<int>
     */
    private function intList(array $values): array
    {
        return array_values(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $values));
    }
}
