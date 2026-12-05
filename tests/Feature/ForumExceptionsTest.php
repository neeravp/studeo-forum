<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Actions\UnmarkBestAnswerAction;
use Studeo\Forum\Actions\UpdateForumAnswerAction;
use Studeo\Forum\Actions\UpdateForumCommentAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Exceptions\DuplicateFlagException;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\ForumException;
use Studeo\Forum\Exceptions\ForumImageException;
use Studeo\Forum\Exceptions\InvalidBestAnswerException;
use Studeo\Forum\Exceptions\InvalidCommentTargetException;
use Studeo\Forum\Exceptions\SelfReactionNotAllowedException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Exceptions\UnsupportedTargetTypeException;
use Studeo\Forum\Exceptions\UserSuspendedException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Tests\Support\PackageInspector;
use Studeo\Forum\Tests\Support\RecordingDenyAuthorizer;

it('defines ForumException as abstract DomainException with final domain subclasses', function (): void {
    $expected = [
        DuplicateFlagException::class,
        ForumContentNotFoundException::class,
        ForumImageException::class,
        InvalidBestAnswerException::class,
        InvalidCommentTargetException::class,
        SelfReactionNotAllowedException::class,
        ThreadLockedException::class,
        UnsupportedTargetTypeException::class,
        UserSuspendedException::class,
    ];

    $baseReflection = new ReflectionClass(ForumException::class);

    expect($baseReflection->isAbstract())->toBeTrue()
        ->and($baseReflection->isSubclassOf(DomainException::class))->toBeTrue();

    $root = PackageInspector::packageRoot();
    $files = PackageInspector::sourceFiles(['Exceptions']);
    $discovered = [];

    foreach ($files as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $className = PackageInspector::classNameFromSource($content);

        expect($className)->not->toBeNull()
            ->and(class_exists((string) $className))->toBeTrue();

        if ($className === ForumException::class) {
            continue;
        }

        /** @var class-string $className */
        $discovered[] = $className;
        $reflection = new ReflectionClass($className);

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isSubclassOf(ForumException::class))->toBeTrue()
            ->and($reflection->isSubclassOf(DomainException::class))->toBeTrue();
    }

    sort($discovered);
    sort($expected);

    expect($discovered)->toBe($expected);
});

it('throws typed ForumException subclasses across mutating action failure paths', function (): void {
    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $post = $thread->post()->firstOrFail();
    $post->update(['author_id' => 'post-author']);
    $lockedThread = ForumThread::factory()->locked()->create(['channel_id' => $channel->id]);
    $lockedPost = $lockedThread->post()->firstOrFail();
    $lockedPost->update(['author_id' => 'locked-author']);
    $otherThread = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $foreignAnswer = ForumAnswer::factory()->create(['thread_id' => $otherThread->id, 'author_id' => 'foreign-author']);
    $ownAnswer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'answer-author']);
    $pendingAnswer = ForumAnswer::factory()->pending()->create(['thread_id' => $thread->id, 'author_id' => 'pending-author']);

    app(SuspendForumUserAction::class)('suspended-user', 'Spam violation', 'moderator');

    $cases = [
        [
            UserSuspendedException::class,
            static fn (): mixed => app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
                'channel_id' => $channel->id,
                'author_id' => 'suspended-user',
                'title' => 'Blocked thread',
                'body' => 'Blocked body.',
            ])),
        ],
        [
            UserSuspendedException::class,
            static fn (): mixed => app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
                'thread_id' => $thread->id,
                'author_id' => 'suspended-user',
                'body' => 'Blocked answer.',
            ])),
        ],
        [
            UserSuspendedException::class,
            static fn (): mixed => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
                'post_id' => $post->id,
                'author_id' => 'suspended-user',
                'body' => 'Blocked comment.',
            ])),
        ],
        [
            ThreadLockedException::class,
            static fn (): mixed => app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
                'thread_id' => $lockedThread->id,
                'author_id' => 'active-user',
                'body' => 'Locked answer.',
            ])),
        ],
        [
            ThreadLockedException::class,
            static fn (): mixed => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
                'post_id' => $lockedPost->id,
                'author_id' => 'active-user',
                'body' => 'Locked comment.',
            ])),
        ],
        [
            ForumContentNotFoundException::class,
            static fn (): mixed => app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
                'thread_id' => 999999,
                'author_id' => 'active-user',
                'body' => 'Missing thread.',
            ])),
        ],
        [
            ForumContentNotFoundException::class,
            static fn (): mixed => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
                'post_id' => 999999,
                'author_id' => 'active-user',
                'body' => 'Missing post.',
            ])),
        ],
        [
            ForumContentNotFoundException::class,
            static fn (): mixed => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
                'answer_id' => 999999,
                'author_id' => 'active-user',
                'body' => 'Missing answer.',
            ])),
        ],
        [
            ForumContentNotFoundException::class,
            static fn (): mixed => app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
                'user_id' => 'voter-1',
                'reactable_type' => 'post',
                'reactable_id' => 999999,
                'type' => ForumReactionType::Like,
            ])),
        ],
        [
            ForumContentNotFoundException::class,
            static fn (): mixed => app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
                'user_id' => 'reporter-1',
                'flaggable_type' => 'post',
                'flaggable_id' => 999999,
                'reason' => ForumFlagReason::Spam,
            ])),
        ],
        [
            SelfReactionNotAllowedException::class,
            static fn (): mixed => app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
                'user_id' => 'post-author',
                'reactable_type' => 'post',
                'reactable_id' => $post->id,
                'type' => ForumReactionType::Like,
            ])),
        ],
        [
            SelfReactionNotAllowedException::class,
            static fn (): mixed => app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
                'user_id' => 'post-author',
                'reactable_type' => 'post',
                'reactable_id' => $post->id,
                'type' => ForumReactionType::Dislike,
            ])),
        ],
        [
            UnsupportedTargetTypeException::class,
            static fn (): mixed => app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
                'user_id' => 'voter-1',
                'reactable_type' => 'thread',
                'reactable_id' => $thread->id,
                'type' => ForumReactionType::Like,
            ])),
        ],
        [
            UnsupportedTargetTypeException::class,
            static fn (): mixed => app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
                'user_id' => 'reporter-1',
                'flaggable_type' => 'thread',
                'flaggable_id' => $thread->id,
                'reason' => ForumFlagReason::Spam,
            ])),
        ],
        [
            InvalidBestAnswerException::class,
            static fn (): mixed => app(MarkBestAnswerAction::class)($thread, $ownAnswer, 'not-author'),
        ],
        [
            InvalidBestAnswerException::class,
            static fn (): mixed => app(MarkBestAnswerAction::class)($thread, $foreignAnswer, 'post-author'),
        ],
        [
            InvalidBestAnswerException::class,
            static fn (): mixed => app(MarkBestAnswerAction::class)($thread, $pendingAnswer, 'post-author'),
        ],
        [
            InvalidCommentTargetException::class,
            static fn (): mixed => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
                'author_id' => 'active-user',
                'body' => 'Missing both targets.',
            ])),
        ],
        [
            InvalidCommentTargetException::class,
            static fn (): mixed => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
                'post_id' => $post->id,
                'answer_id' => $foreignAnswer->id,
                'author_id' => 'active-user',
                'body' => 'Mismatched post and answer.',
            ])),
        ],
    ];

    foreach ($cases as [$expectedClass, $call]) {
        $caught = null;

        try {
            $call();
        } catch (Throwable $exception) {
            $caught = $exception;
        }

        expect($caught)->toBeInstanceOf($expectedClass)
            ->toBeInstanceOf(ForumException::class)
            ->toBeInstanceOf(DomainException::class);
    }

    app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'dup-user',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ]));

    expect(fn () => app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'dup-user',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Inappropriate,
    ])))->toThrow(DuplicateFlagException::class);

    $orphanThread = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $orphanAnswer = ForumAnswer::factory()->create(['thread_id' => $orphanThread->id]);
    $lockedComment = ForumComment::factory()->create(['post_id' => $lockedPost->id]);
    $openComment = ForumComment::factory()->create(['post_id' => $post->id]);
    $lockedAnswer = ForumAnswer::factory()->create(['thread_id' => $lockedThread->id]);
    ForumPost::query()->where('thread_id', $orphanThread->id)->delete();

    expect(fn () => app(UpdateForumThreadAction::class)($orphanThread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'editor',
        'title' => 'Missing root post',
        'body' => 'Missing root post.',
    ]), 'editor'))->toThrow(ForumContentNotFoundException::class)
        ->and(fn () => app(DeleteForumThreadAction::class)($orphanThread, 'editor'))
        ->toThrow(ForumContentNotFoundException::class)
        ->and(fn () => app(MarkBestAnswerAction::class)($orphanThread, $orphanAnswer, 'editor'))
        ->toThrow(ForumContentNotFoundException::class)
        ->and(fn () => app(UnmarkBestAnswerAction::class)($orphanThread, 'editor'))
        ->toThrow(ForumContentNotFoundException::class)
        ->and(fn () => app(UnmarkBestAnswerAction::class)($thread, 'not-author'))
        ->toThrow(InvalidBestAnswerException::class)
        ->and(fn () => app(UpdateForumAnswerAction::class)($ownAnswer, 'Blocked edit', 'suspended-user'))
        ->toThrow(UserSuspendedException::class)
        ->and(fn () => app(UpdateForumAnswerAction::class)($lockedAnswer, 'Locked edit', 'active-user'))
        ->toThrow(ThreadLockedException::class)
        ->and(fn () => app(UpdateForumCommentAction::class)($openComment, 'Blocked edit', 'suspended-user'))
        ->toThrow(UserSuspendedException::class)
        ->and(fn () => app(UpdateForumCommentAction::class)($lockedComment, 'Locked edit', 'active-user'))
        ->toThrow(ThreadLockedException::class);
});

it('keeps AuthorizationException distinct from ForumException on authorizer denials', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $channel = ForumChannel::factory()->create();
    $caught = null;

    try {
        app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
            'channel_id' => $channel->id,
            'author_id' => 'user-1',
            'title' => 'Denied thread',
            'body' => 'Denied body.',
        ]));
    } catch (Throwable $exception) {
        $caught = $exception;
    }

    expect($caught)->toBeInstanceOf(AuthorizationException::class)
        ->and($caught)->not->toBeInstanceOf(ForumException::class);
});
