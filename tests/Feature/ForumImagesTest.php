<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumAnswerAction;
use Studeo\Forum\Actions\DeleteForumChannelAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\PruneOrphanedForumImagesAction;
use Studeo\Forum\Actions\UpdateForumAnswerAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Actions\UploadForumImageAction;
use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Data\ForumUploadedImageData;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumImageUploaded;
use Studeo\Forum\Exceptions\ForumImageException;
use Studeo\Forum\Exceptions\UserSuspendedException;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumImage;
use Studeo\Forum\Models\ForumUserSuspension;

use function Pest\Laravel\postJson;

function createForumPngBytes(int $width = 120, int $height = 90): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#2563eb'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

/**
 * @param  list<ForumAbility>  $abilities
 */
function bindAllowedAbilities(array $abilities): void
{
    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class($abilities) implements ForumAuthorizer
    {
        /**
         * @param  list<ForumAbility>  $abilities
         */
        public function __construct(private readonly array $abilities) {}

        public function allows(ForumAuthorizationContext $context): bool
        {
            return in_array($context->ability, $this->abilities, true);
        }
    });
}

function bindHttpForumActor(?string $actorId): void
{
    app()->instance(ForumActorResolver::class, new class($actorId) implements ForumActorResolver
    {
        public function __construct(private readonly ?string $actorId) {}

        public function resolveActorId(): ?string
        {
            return $this->actorId;
        }
    });
}

beforeEach(function (): void {
    Storage::fake('public');
});

afterEach(function (): void {
    Forum::flushState();
});

it('uploads an image via studeo/images, stores an unattached ForumImage row, and dispatches ForumImageUploaded post-commit', function (): void {
    $dispatched = [];
    Event::listen(ForumImageUploaded::class, function (ForumImageUploaded $event) use (&$dispatched): void {
        $dispatched[] = $event;
    });

    $result = app(UploadForumImageAction::class)(createForumPngBytes(160, 120), 'author-1');

    expect($result)->toBeInstanceOf(ForumUploadedImageData::class)
        ->and($result->directory)->toStartWith('images/')
        ->and($result->preset)->toBe('image')
        ->and($result->width)->toBe(160)
        ->and($result->height)->toBe(120)
        ->and($result->url)->toContain("{$result->directory}/160.webp")
        ->and($result->srcset)->toContain("{$result->directory}/160.webp 160w")
        ->and(Storage::disk('public')->exists("{$result->directory}/160.webp"))->toBeTrue();

    $record = ForumImage::query()->findOrFail($result->id);

    expect($record->user_id)->toBe('author-1')
        ->and($record->disk)->toBe('public')
        ->and($record->directory)->toBe($result->directory)
        ->and($record->imageable_type)->toBeNull()
        ->and($record->imageable_id)->toBeNull()
        ->and($dispatched)->toHaveCount(1)
        ->and($dispatched[0]->imageId)->toBe($record->id)
        ->and($dispatched[0]->directory)->toBe($result->directory);
});

it('suppresses ForumImageUploaded and cleans up DB rows when enclosing transaction rolls back', function (): void {
    $dispatched = [];
    Event::listen(ForumImageUploaded::class, function (ForumImageUploaded $event) use (&$dispatched): void {
        $dispatched[] = $event;
    });

    try {
        DB::transaction(function (): void {
            app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');

            throw new RuntimeException('Rollback test');
        });
    } catch (RuntimeException) {
    }

    expect(ForumImage::query()->count())->toBe(0)
        ->and($dispatched)->toBeEmpty();
});

it('allows upload with any single authoring ability and denies actors lacking authoring abilities', function (): void {
    foreach ([
        ForumAbility::ThreadCreate,
        ForumAbility::ThreadUpdate,
        ForumAbility::AnswerCreate,
        ForumAbility::AnswerUpdate,
    ] as $ability) {
        bindAllowedAbilities([$ability]);
        $uploaded = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');
        expect($uploaded->id)->toBeGreaterThan(0);
    }

    bindAllowedAbilities([ForumAbility::PostReact]);

    expect(fn () => app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1'))
        ->toThrow(AuthorizationException::class);
});

it('rejects uploads when disabled, suspended, or given non-image bytes without leaving orphan files or DB rows', function (): void {
    config()->set('forum.images.enabled', false);

    expect(fn () => app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1'))
        ->toThrow(ForumImageException::class);

    config()->set('forum.images.enabled', true);

    ForumUserSuspension::create(['user_id' => 'suspended-user', 'reason' => 'Abuse']);

    expect(fn () => app(UploadForumImageAction::class)(createForumPngBytes(), 'suspended-user'))
        ->toThrow(UserSuspendedException::class);

    expect(fn () => app(UploadForumImageAction::class)('<svg><script>alert(1)</script></svg>', 'author-1'))
        ->toThrow(ForumImageException::class);

    expect(ForumImage::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('attaches uploader images on thread/answer save, blocks cross-user hijacking, and detaches removed images on edit', function (): void {
    $channel = ForumChannel::factory()->create();

    $imgA = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');
    $imgB = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');
    $otherUsersImg = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-2');

    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Thread with uploaded diagram',
        'body' => "Look here: ![diagram]({$imgA->url}) and ![stolen]({$otherUsersImg->url})",
    ]));

    $post = $thread->post()->firstOrFail();
    $imgARecord = ForumImage::query()->findOrFail($imgA->id);
    $stolenRecord = ForumImage::query()->findOrFail($otherUsersImg->id);

    expect($imgARecord->imageable_type)->toBe('post')
        ->and($imgARecord->imageable_id)->toBe($post->id)
        ->and($stolenRecord->imageable_type)->toBeNull()
        ->and($stolenRecord->imageable_id)->toBeNull();

    // Update thread: swap imgA for imgB
    app(UpdateForumThreadAction::class)($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Thread with uploaded diagram',
        'body' => "Updated: ![diagram-2]({$imgB->url})",
    ]), 'author-1');

    $imgAAfter = ForumImage::query()->findOrFail($imgA->id);
    $imgBRecord = ForumImage::query()->findOrFail($imgB->id);

    expect($imgAAfter->imageable_type)->toBeNull()
        ->and($imgAAfter->imageable_id)->toBeNull()
        ->and($imgBRecord->imageable_type)->toBe('post')
        ->and($imgBRecord->imageable_id)->toBe($post->id);

    // Answer attach & detach lifecycle
    $ansImg1 = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-2');
    $ansImg2 = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-2');

    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'author-2',
        'body' => "Answer image: ![a1]({$ansImg1->url})",
    ]));

    $ansImg1Record = ForumImage::query()->findOrFail($ansImg1->id);

    expect($ansImg1Record->imageable_type)->toBe('answer')
        ->and($ansImg1Record->imageable_id)->toBe($answer->id);

    app(UpdateForumAnswerAction::class)($answer, "Answer image 2: ![a2]({$ansImg2->url})", 'author-2');

    $ansImg1After = ForumImage::query()->findOrFail($ansImg1->id);
    $ansImg2Record = ForumImage::query()->findOrFail($ansImg2->id);

    expect($ansImg1After->imageable_type)->toBeNull()
        ->and($ansImg1After->imageable_id)->toBeNull()
        ->and($ansImg2Record->imageable_type)->toBe('answer')
        ->and($ansImg2Record->imageable_id)->toBe($answer->id);
});

it('purges attached DB rows and disk directories post-commit when deleting answer, thread, or channel, and preserves disk files on rollback', function (): void {
    $channel = ForumChannel::factory()->create();
    $threadImg = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');
    $answerImg = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-2');

    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Thread for deletion cleanup',
        'body' => "![thread]({$threadImg->url})",
    ]));

    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'author-2',
        'body' => "![answer]({$answerImg->url})",
    ]));

    // Rollback must NOT delete stored files on disk
    try {
        DB::transaction(function () use ($answer): void {
            app(DeleteForumAnswerAction::class)($answer->fresh() ?? $answer, 'author-2');

            throw new RuntimeException('Abort deletion');
        });
    } catch (RuntimeException) {
    }

    expect(ForumImage::query()->find($answerImg->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$answerImg->directory}/120.webp"))->toBeTrue();

    // Real answer deletion cleans up answer image DB row and disk files
    app(DeleteForumAnswerAction::class)($answer->fresh() ?? $answer, 'author-2');

    expect(ForumImage::query()->find($answerImg->id))->toBeNull()
        ->and(Storage::disk('public')->exists("{$answerImg->directory}/120.webp"))->toBeFalse()
        ->and(Storage::disk('public')->exists("{$threadImg->directory}/120.webp"))->toBeTrue();

    // Real thread deletion cleans up thread post image
    app(DeleteForumThreadAction::class)($thread->fresh() ?? $thread, 'author-1');

    expect(ForumImage::query()->find($threadImg->id))->toBeNull()
        ->and(Storage::disk('public')->exists("{$threadImg->directory}/120.webp"))->toBeFalse();

    // Channel deletion cleans up remaining thread/answer images
    $chanImg = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');
    app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Channel cascade cleanup',
        'body' => "![chan]({$chanImg->url})",
    ]));

    app(DeleteForumChannelAction::class)($channel->fresh() ?? $channel, 'author-1');

    expect(ForumImage::query()->find($chanImg->id))->toBeNull()
        ->and(Storage::disk('public')->exists("{$chanImg->directory}/120.webp"))->toBeFalse();
});

it('prunes expired unattached draft images while keeping recent drafts and attached images', function (): void {
    $channel = ForumChannel::factory()->create();

    $attached = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');
    app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Attached stays forever',
        'body' => "![keep]({$attached->url})",
    ]));

    ForumImage::query()->whereKey($attached->id)->update(['updated_at' => now()->subDays(10)]);

    $staleOrphan = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');
    ForumImage::query()->whereKey($staleOrphan->id)->update(['updated_at' => now()->subHours(30)]);

    $freshOrphan = app(UploadForumImageAction::class)(createForumPngBytes(), 'author-1');

    $pruned = app(PruneOrphanedForumImagesAction::class)();

    expect($pruned)->toBe(1)
        ->and(ForumImage::query()->find($staleOrphan->id))->toBeNull()
        ->and(Storage::disk('public')->exists("{$staleOrphan->directory}/120.webp"))->toBeFalse()
        ->and(ForumImage::query()->find($attached->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$attached->directory}/120.webp"))->toBeTrue()
        ->and(ForumImage::query()->find($freshOrphan->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$freshOrphan->directory}/120.webp"))->toBeTrue();
});

it('exposes the opt-in POST /api/forum/images endpoint with auth, suspension, and validation mapping', function (): void {
    config()->set('forum.routes.enabled', true);
    (new ForumServiceProvider(app()))->boot();

    $file = UploadedFile::fake()->createWithContent('diagram.png', createForumPngBytes());

    bindHttpForumActor(null);
    postJson('/api/forum/images', ['image' => $file])->assertUnauthorized();

    bindHttpForumActor('actor-1');
    postJson('/api/forum/images', ['image' => UploadedFile::fake()->createWithContent('bad.txt', 'not an image')])
        ->assertUnprocessable();

    $response = postJson('/api/forum/images', ['image' => $file])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'directory', 'url', 'srcset', 'width', 'height', 'preset']]);

    expect((string) $response->json('data.directory'))->toStartWith('images/');

    bindAllowedAbilities([ForumAbility::PostReact]);
    postJson('/api/forum/images', ['image' => $file])->assertForbidden();

    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return true;
        }
    });

    ForumUserSuspension::create(['user_id' => 'actor-1', 'reason' => 'Abuse']);
    postJson('/api/forum/images', ['image' => $file])->assertForbidden();
});
