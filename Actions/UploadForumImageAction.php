<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use SplFileInfo;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumUploadedImageData;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumImageUploaded;
use Studeo\Forum\Exceptions\ForumImageException;
use Studeo\Forum\Models\ForumImage;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Images\Data\StoredImage;
use Studeo\Images\Exceptions\ImageRejected;
use Studeo\Images\Images;
use Throwable;

final class UploadForumImageAction
{
    /**
     * @var list<ForumAbility>
     */
    private const array AUTHORING_ABILITIES = [
        ForumAbility::ThreadCreate,
        ForumAbility::ThreadUpdate,
        ForumAbility::AnswerCreate,
        ForumAbility::AnswerUpdate,
    ];

    public function __construct(
        private readonly Images $images,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumParticipationGuard $participation,
    ) {}

    public function __invoke(string|SplFileInfo $source, string $actorId): ForumUploadedImageData
    {
        $this->authorizeUpload($actorId);
        $this->guardUploadsEnabled();
        $this->participation->ensureNotSuspended($actorId);

        $stored = $this->storeImage($source, $this->resolvePreset());
        $image = $this->persistAndDispatch($stored, $actorId);

        return $this->toUploadedImageData($image, $stored);
    }

    private function authorizeUpload(string $actorId): void
    {
        if (! $this->hasAnyAuthoringAbility($actorId)) {
            throw new AuthorizationException('You are not authorized to upload forum images.');
        }
    }

    private function hasAnyAuthoringAbility(string $actorId): bool
    {
        return array_any(
            self::AUTHORING_ABILITIES,
            fn (ForumAbility $ability): bool => $this->authorizer->allows(new ForumAuthorizationContext($actorId, $ability)),
        );
    }

    private function guardUploadsEnabled(): void
    {
        if (! (bool) config('forum.images.enabled', true)) {
            throw ForumImageException::uploadsDisabled();
        }
    }

    private function resolvePreset(): string
    {
        $preset = config('forum.images.preset', 'image');

        return $this->isValidPreset($preset) ? $preset : 'image';
    }

    /**
     * @phpstan-assert-if-true non-empty-string $preset
     */
    private function isValidPreset(mixed $preset): bool
    {
        return is_string($preset) && $preset !== '';
    }

    private function storeImage(string|SplFileInfo $source, string $preset): StoredImage
    {
        try {
            return $this->images->store($source, $preset);
        } catch (ImageRejected $exception) {
            throw ForumImageException::rejected($exception->reason);
        } catch (Throwable $exception) {
            throw ForumImageException::storageFailed($exception->getMessage());
        }
    }

    private function persistAndDispatch(StoredImage $stored, string $actorId): ForumImage
    {
        try {
            return DB::transaction(function () use ($stored, $actorId): ForumImage {
                $image = $this->createImageRecord($stored, $actorId);
                $this->dispatchUploadedEvent($image);

                return $image;
            });
        } catch (Throwable $exception) {
            $this->images->delete($stored->directory, $stored->preset);

            throw $exception;
        }
    }

    private function createImageRecord(StoredImage $stored, string $actorId): ForumImage
    {
        return ForumImage::create([
            'user_id' => $actorId,
            'disk' => $stored->disk,
            'directory' => $stored->directory,
            'preset' => $stored->preset,
            'width' => $stored->width,
            'height' => $stored->height,
        ]);
    }

    private function dispatchUploadedEvent(ForumImage $image): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumImageUploaded(
            imageId: $image->id,
            userId: $image->user_id,
            directory: $image->directory,
            preset: $image->preset,
            width: $image->width,
            height: $image->height,
        )));
    }

    private function toUploadedImageData(ForumImage $image, StoredImage $stored): ForumUploadedImageData
    {
        $urls = $this->images->urls($stored->directory, $stored->preset);
        $masterUrl = $urls[$stored->width] ?? (reset($urls) ?: '');
        $srcset = $this->images->srcset($stored->directory, $stored->preset);

        return ForumUploadedImageData::fromModel($image, $masterUrl, $srcset);
    }
}
