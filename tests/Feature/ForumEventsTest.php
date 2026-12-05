<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Studeo\Forum\Actions\AwardForumReputationPointsAction;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumAnswerAction;
use Studeo\Forum\Actions\DeleteForumChannelAction;
use Studeo\Forum\Actions\DeleteForumCommentAction;
use Studeo\Forum\Actions\DeleteForumTagAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\LockForumThreadAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Actions\ModerateForumContentAction;
use Studeo\Forum\Actions\PinForumChannelAction;
use Studeo\Forum\Actions\PinForumThreadAction;
use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Actions\SaveForumTagAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Actions\ToggleForumChannelEnabledAction;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Actions\ToggleForumThreadEnabledAction;
use Studeo\Forum\Actions\UnmarkBestAnswerAction;
use Studeo\Forum\Actions\UnsuspendForumUserAction;
use Studeo\Forum\Actions\UpdateForumAnswerAction;
use Studeo\Forum\Actions\UpdateForumCommentAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Events\BestAnswerMarked;
use Studeo\Forum\Events\BestAnswerUnmarked;
use Studeo\Forum\Events\ForumAnswerCreated;
use Studeo\Forum\Events\ForumAnswerDeleted;
use Studeo\Forum\Events\ForumAnswerUpdated;
use Studeo\Forum\Events\ForumChannelDeleted;
use Studeo\Forum\Events\ForumChannelEnabledToggled;
use Studeo\Forum\Events\ForumChannelPinned;
use Studeo\Forum\Events\ForumChannelSaved;
use Studeo\Forum\Events\ForumCommentCreated;
use Studeo\Forum\Events\ForumCommentDeleted;
use Studeo\Forum\Events\ForumCommentUpdated;
use Studeo\Forum\Events\ForumContentFlagged;
use Studeo\Forum\Events\ForumContentModerated;
use Studeo\Forum\Events\ForumImageUploaded;
use Studeo\Forum\Events\ForumReactionToggled;
use Studeo\Forum\Events\ForumReputationAwarded;
use Studeo\Forum\Events\ForumTagDeleted;
use Studeo\Forum\Events\ForumTagSaved;
use Studeo\Forum\Events\ForumThreadCreated;
use Studeo\Forum\Events\ForumThreadDeleted;
use Studeo\Forum\Events\ForumThreadEnabledToggled;
use Studeo\Forum\Events\ForumThreadLocked;
use Studeo\Forum\Events\ForumThreadPinned;
use Studeo\Forum\Events\ForumThreadUpdated;
use Studeo\Forum\Events\ForumUserSuspended;
use Studeo\Forum\Events\ForumUserUnsuspended;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Tests\Support\PackageInspector;

/**
 * @return list<class-string>
 */
function forumEventClasses(): array
{
    return [
        BestAnswerMarked::class,
        BestAnswerUnmarked::class,
        ForumAnswerCreated::class,
        ForumAnswerDeleted::class,
        ForumAnswerUpdated::class,
        ForumChannelDeleted::class,
        ForumChannelEnabledToggled::class,
        ForumChannelPinned::class,
        ForumChannelSaved::class,
        ForumCommentCreated::class,
        ForumCommentDeleted::class,
        ForumCommentUpdated::class,
        ForumContentFlagged::class,
        ForumContentModerated::class,
        ForumImageUploaded::class,
        ForumReactionToggled::class,
        ForumReputationAwarded::class,
        ForumTagDeleted::class,
        ForumTagSaved::class,
        ForumThreadCreated::class,
        ForumThreadDeleted::class,
        ForumThreadEnabledToggled::class,
        ForumThreadLocked::class,
        ForumThreadPinned::class,
        ForumThreadUpdated::class,
        ForumUserSuspended::class,
        ForumUserUnsuspended::class,
    ];
}

it('declares all domain events as final readonly scalar or enum payloads without Eloquent models', function (): void {
    $expected = forumEventClasses();
    sort($expected);

    $root = PackageInspector::packageRoot();
    $files = PackageInspector::sourceFiles(['Events']);
    $discovered = [];

    foreach ($files as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $className = PackageInspector::classNameFromSource($content);

        expect($className)->not->toBeNull()
            ->and(class_exists((string) $className))->toBeTrue();

        /** @var class-string $className */
        $discovered[] = $className;
        $reflection = new ReflectionClass($className);

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue();

        foreach ($reflection->getProperties() as $property) {
            $type = $property->getType();

            expect($type)->toBeInstanceOf(ReflectionNamedType::class);
            /** @var ReflectionNamedType $type */
            $typeName = $type->getName();
            $isScalar = in_array($typeName, ['int', 'string', 'bool'], true);
            $isForumEnum = enum_exists($typeName) && str_starts_with($typeName, 'Studeo\\Forum\\Enums\\');

            expect($isScalar || $isForumEnum)->toBeTrue()
                ->and(is_a($typeName, Model::class, true))->toBeFalse()
                ->and(is_a($typeName, DateTimeInterface::class, true))->toBeFalse();
        }
    }

    sort($discovered);

    expect($discovered)->toBe($expected);
});

it('dispatches scalar and enum events post-commit across channel, tag, thread, answer, comment, best-answer, moderation and suspension actions', function (): void {
    Event::fake(forumEventClasses());

    $channelAction = app(SaveForumChannelAction::class);
    $channel = $channelAction(ForumChannelInput::fromValidated([
        'name' => 'Events Channel',
        'slug' => 'events-channel',
    ]), 'admin-1');

    Event::assertDispatched(ForumChannelSaved::class, static fn (ForumChannelSaved $event): bool => $event->channelId === $channel->id
        && $event->slug === 'events-channel'
        && $event->actorId === 'admin-1'
        && $event->isCreated === true);

    Event::fake(forumEventClasses());
    app(SaveForumChannelAction::class)(ForumChannelInput::fromValidated([
        'name' => 'Events Channel Updated',
        'slug' => 'events-channel',
    ]), 'admin-2', $channel);

    Event::assertDispatched(ForumChannelSaved::class, static fn (ForumChannelSaved $event): bool => $event->channelId === $channel->id
        && $event->slug === 'events-channel'
        && $event->actorId === 'admin-2'
        && $event->isCreated === false);

    Event::fake(forumEventClasses());
    $tag = app(SaveForumTagAction::class)(ForumTagInput::fromValidated(['name' => 'Events', 'slug' => 'events']), 'admin-1');

    Event::assertDispatched(ForumTagSaved::class, static fn (ForumTagSaved $event): bool => $event->tagId === $tag->id
        && $event->slug === 'events'
        && $event->actorId === 'admin-1'
        && $event->isCreated === true);

    Event::fake(forumEventClasses());
    app(SaveForumTagAction::class)(ForumTagInput::fromValidated(['name' => 'Events Updated', 'slug' => 'events']), 'admin-2', $tag);

    Event::assertDispatched(ForumTagSaved::class, static fn (ForumTagSaved $event): bool => $event->tagId === $tag->id
        && $event->actorId === 'admin-2'
        && $event->isCreated === false);

    Event::fake(forumEventClasses());
    $activeThread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Active thread for event tests',
        'body' => 'Clean thread body.',
    ]));
    $activePost = $activeThread->post()->firstOrFail();

    Event::assertDispatched(ForumThreadCreated::class, static fn (ForumThreadCreated $event): bool => $event->threadId === $activeThread->id
        && $event->postId === $activePost->id
        && $event->channelId === $channel->id
        && $event->authorId === 'author-1'
        && $event->status === ForumPostStatus::Active);
    Event::assertDispatched(ForumReputationAwarded::class, static fn (ForumReputationAwarded $event): bool => $event->userId === 'author-1'
        && $event->action === 'thread_created'
        && $event->referenceType === 'thread'
        && $event->referenceId === $activeThread->id);

    Event::fake(forumEventClasses());
    $pendingThread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-2',
        'title' => 'Filtered thread',
        'body' => 'Contains banned casino keyword.',
    ]));
    $pendingPost = $pendingThread->post()->firstOrFail();

    Event::assertDispatched(ForumThreadCreated::class, static fn (ForumThreadCreated $event): bool => $event->threadId === $pendingThread->id
        && $event->postId === $pendingPost->id
        && $event->status === ForumPostStatus::PendingModeration);
    Event::assertNotDispatched(ForumReputationAwarded::class);

    Event::fake(forumEventClasses());
    app(UpdateForumThreadAction::class)($activeThread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'editor-1',
        'title' => 'Updated active thread',
        'body' => 'Updated body.',
    ]), 'editor-1');

    Event::assertDispatched(ForumThreadUpdated::class, static fn (ForumThreadUpdated $event): bool => $event->threadId === $activeThread->id
        && $event->channelId === $channel->id
        && $event->actorId === 'editor-1');

    Event::fake(forumEventClasses());
    app(PinForumThreadAction::class)($activeThread, 'mod-1', true);
    Event::assertDispatched(ForumThreadPinned::class, static fn (ForumThreadPinned $event): bool => $event->threadId === $activeThread->id
        && $event->actorId === 'mod-1'
        && $event->isPinned === true);

    Event::fake(forumEventClasses());
    app(PinForumThreadAction::class)($activeThread, 'mod-1', false);
    Event::assertDispatched(ForumThreadPinned::class, static fn (ForumThreadPinned $event): bool => $event->threadId === $activeThread->id
        && $event->isPinned === false);

    Event::fake(forumEventClasses());
    app(LockForumThreadAction::class)($activeThread, 'mod-1', true);
    Event::assertDispatched(ForumThreadLocked::class, static fn (ForumThreadLocked $event): bool => $event->threadId === $activeThread->id
        && $event->actorId === 'mod-1'
        && $event->isLocked === true);

    Event::fake(forumEventClasses());
    app(LockForumThreadAction::class)($activeThread, 'mod-1', false);
    Event::assertDispatched(ForumThreadLocked::class, static fn (ForumThreadLocked $event): bool => $event->threadId === $activeThread->id
        && $event->isLocked === false);

    Event::fake(forumEventClasses());
    $answerOne = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $activeThread->id,
        'author_id' => 'answerer-1',
        'body' => 'First answer body.',
    ]));

    Event::assertDispatched(ForumAnswerCreated::class, static fn (ForumAnswerCreated $event): bool => $event->answerId === $answerOne->id
        && $event->threadId === $activeThread->id
        && $event->authorId === 'answerer-1'
        && $event->status === ForumPostStatus::Active);
    Event::assertDispatched(ForumReputationAwarded::class, static fn (ForumReputationAwarded $event): bool => $event->userId === 'answerer-1'
        && $event->action === 'answer_posted'
        && $event->referenceId === $answerOne->id);

    Event::fake(forumEventClasses());
    $questionComment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => $activePost->id,
        'author_id' => 'commenter-1',
        'body' => 'Question comment.',
    ]));

    Event::assertDispatched(ForumCommentCreated::class, static fn (ForumCommentCreated $event): bool => $event->commentId === $questionComment->id
        && $event->postId === $activePost->id
        && $event->answerId === null
        && $event->authorId === 'commenter-1'
        && $event->status === ForumPostStatus::Active);

    Event::fake(forumEventClasses());
    $answerComment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'answer_id' => $answerOne->id,
        'author_id' => 'commenter-2',
        'body' => 'Answer comment.',
    ]));

    Event::assertDispatched(ForumCommentCreated::class, static fn (ForumCommentCreated $event): bool => $event->commentId === $answerComment->id
        && $event->postId === $activePost->id
        && $event->answerId === $answerOne->id
        && $event->authorId === 'commenter-2');

    $answerTwo = ForumAnswer::factory()->create(['thread_id' => $activeThread->id, 'author_id' => 'answerer-2']);

    Event::fake(forumEventClasses());
    app(MarkBestAnswerAction::class)($activeThread, $answerOne, 'author-1');
    Event::assertDispatched(BestAnswerMarked::class, static fn (BestAnswerMarked $event): bool => $event->threadId === $activeThread->id
        && $event->answerId === $answerOne->id
        && $event->previousAnswerId === null
        && $event->actorId === 'author-1');

    Event::fake(forumEventClasses());
    app(MarkBestAnswerAction::class)($activeThread, $answerTwo, 'author-1');
    Event::assertDispatched(BestAnswerMarked::class, static fn (BestAnswerMarked $event): bool => $event->threadId === $activeThread->id
        && $event->answerId === $answerTwo->id
        && $event->previousAnswerId === $answerOne->id
        && $event->actorId === 'author-1');

    Event::fake(forumEventClasses());
    app(ModerateForumContentAction::class)($pendingPost, ForumPostStatus::Active, 'mod-2');
    Event::assertDispatched(ForumContentModerated::class, static fn (ForumContentModerated $event): bool => $event->contentType === 'post'
        && $event->contentId === $pendingPost->id
        && $event->threadId === $pendingThread->id
        && $event->actorId === 'mod-2'
        && $event->previousStatus === ForumPostStatus::PendingModeration
        && $event->status === ForumPostStatus::Active);
    Event::assertDispatched(ForumReputationAwarded::class, static fn (ForumReputationAwarded $event): bool => $event->userId === 'author-2'
        && $event->action === 'thread_created'
        && $event->referenceId === $pendingThread->id);

    $until = Carbon::now()->addDays(2)->startOfSecond();

    Event::fake(forumEventClasses());
    $tempSuspension = app(SuspendForumUserAction::class)('bad-user-1', 'Spam', 'mod-3', $until);
    Event::assertDispatched(ForumUserSuspended::class, static fn (ForumUserSuspended $event): bool => $event->suspensionId === $tempSuspension->id
        && $event->userId === 'bad-user-1'
        && $event->actorId === 'mod-3'
        && $event->reason === 'Spam'
        && $event->suspendedUntil === $until->toIso8601String());

    Event::fake(forumEventClasses());
    $permSuspension = app(SuspendForumUserAction::class)('bad-user-2', 'Abuse', 'mod-3');
    Event::assertDispatched(ForumUserSuspended::class, static fn (ForumUserSuspended $event): bool => $event->suspensionId === $permSuspension->id
        && $event->userId === 'bad-user-2'
        && $event->actorId === 'mod-3'
        && $event->suspendedUntil === null);

    Event::fake(forumEventClasses());
    app(DeleteForumThreadAction::class)($activeThread, 'mod-4');
    Event::assertDispatched(ForumThreadDeleted::class, static fn (ForumThreadDeleted $event): bool => $event->threadId === $activeThread->id
        && $event->channelId === $channel->id
        && $event->authorId === 'author-1'
        && $event->actorId === 'mod-4');
    Event::assertDispatched(ForumReputationAwarded::class, static fn (ForumReputationAwarded $event): bool => $event->userId === 'author-1'
        && $event->action === 'thread_deleted'
        && $event->referenceId === $activeThread->id);

    Event::fake(forumEventClasses());
    app(PinForumChannelAction::class)($channel, 'admin-1', true);
    Event::assertDispatched(ForumChannelPinned::class, static fn (ForumChannelPinned $e): bool => $e->channelId === $channel->id && $e->isPinned === true);

    Event::fake(forumEventClasses());
    app(ToggleForumChannelEnabledAction::class)($channel, 'admin-1', false);
    Event::assertDispatched(ForumChannelEnabledToggled::class, static fn (ForumChannelEnabledToggled $e): bool => $e->channelId === $channel->id && $e->isEnabled === false);

    Event::fake(forumEventClasses());
    app(ToggleForumThreadEnabledAction::class)($pendingThread, 'admin-1', false);
    Event::assertDispatched(ForumThreadEnabledToggled::class, static fn (ForumThreadEnabledToggled $e): bool => $e->threadId === $pendingThread->id && $e->isEnabled === false);

    $crudAnswer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $pendingThread->id,
        'author_id' => 'crud-answerer',
        'body' => 'CRUD answer body.',
    ]));
    $crudComment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'answer_id' => $crudAnswer->id,
        'author_id' => 'crud-commenter',
        'body' => 'CRUD comment body.',
    ]));
    app(MarkBestAnswerAction::class)($pendingThread, $crudAnswer, 'author-2');

    Event::fake(forumEventClasses());
    app(UpdateForumAnswerAction::class)($crudAnswer, 'Updated CRUD answer body.', 'mod-5');
    Event::assertDispatched(ForumAnswerUpdated::class, static fn (ForumAnswerUpdated $e): bool => $e->answerId === $crudAnswer->id);

    Event::fake(forumEventClasses());
    app(UpdateForumCommentAction::class)($crudComment, 'Updated CRUD comment body.', 'mod-5');
    Event::assertDispatched(ForumCommentUpdated::class, static fn (ForumCommentUpdated $e): bool => $e->commentId === $crudComment->id);

    Event::fake(forumEventClasses());
    app(UnmarkBestAnswerAction::class)($pendingThread, 'author-2');
    Event::assertDispatched(BestAnswerUnmarked::class, static fn (BestAnswerUnmarked $e): bool => $e->threadId === $pendingThread->id && $e->previousAnswerId === $crudAnswer->id);

    Event::fake(forumEventClasses());
    app(DeleteForumCommentAction::class)($crudComment, 'mod-5');
    Event::assertDispatched(ForumCommentDeleted::class, static fn (ForumCommentDeleted $e): bool => $e->commentId === $crudComment->id);

    Event::fake(forumEventClasses());
    app(DeleteForumAnswerAction::class)($crudAnswer, 'mod-5');
    Event::assertDispatched(ForumAnswerDeleted::class, static fn (ForumAnswerDeleted $e): bool => $e->answerId === $crudAnswer->id);

    Event::fake(forumEventClasses());
    app(UnsuspendForumUserAction::class)('bad-user-1', 'mod-5');
    Event::assertDispatched(ForumUserUnsuspended::class, static fn (ForumUserUnsuspended $e): bool => $e->userId === 'bad-user-1');

    Event::fake(forumEventClasses());
    app(DeleteForumTagAction::class)($tag, 'mod-5');
    Event::assertDispatched(ForumTagDeleted::class, static fn (ForumTagDeleted $e): bool => $e->tagId === $tag->id);

    Event::fake(forumEventClasses());
    app(DeleteForumChannelAction::class)($channel, 'mod-5');
    Event::assertDispatched(ForumChannelDeleted::class, static fn (ForumChannelDeleted $e): bool => $e->channelId === $channel->id);
});

it('dispatches reaction, flagging and reputation events with exact payloads', function (): void {
    $post = ForumPost::factory()->create(['author_id' => 'post-author']);

    Event::fake(forumEventClasses());
    app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));

    Event::assertDispatched(ForumReactionToggled::class, static fn (ForumReactionToggled $event): bool => $event->userId === 'voter-1'
        && $event->reactableType === 'post'
        && $event->reactableId === $post->id
        && $event->type === ForumReactionType::Like
        && $event->scope === 'vote'
        && $event->action === 'added');

    Event::fake(forumEventClasses());
    app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Dislike,
    ]));

    Event::assertDispatched(ForumReactionToggled::class, static fn (ForumReactionToggled $event): bool => $event->type === ForumReactionType::Dislike
        && $event->scope === 'vote'
        && $event->action === 'switched');

    Event::fake(forumEventClasses());
    app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Dislike,
    ]));

    Event::assertDispatched(ForumReactionToggled::class, static fn (ForumReactionToggled $event): bool => $event->type === ForumReactionType::Dislike
        && $event->scope === 'vote'
        && $event->action === 'removed');

    Event::fake(forumEventClasses());
    app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'post-author',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Bookmark,
    ]));

    Event::assertDispatched(ForumReactionToggled::class, static fn (ForumReactionToggled $event): bool => $event->userId === 'post-author'
        && $event->type === ForumReactionType::Bookmark
        && $event->scope === 'bookmark'
        && $event->action === 'added');

    config()->set('forum.moderation.flag_threshold_for_quarantine', 2);

    Event::fake(forumEventClasses());
    $flagOne = app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ]));

    Event::assertDispatched(ForumContentFlagged::class, static fn (ForumContentFlagged $event): bool => $event->flagId === $flagOne->id
        && $event->userId === 'reporter-1'
        && $event->flaggableType === 'post'
        && $event->flaggableId === $post->id
        && $event->reason === ForumFlagReason::Spam
        && $event->quarantined === false);

    Event::fake(forumEventClasses());
    $flagTwo = app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-2',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Harassment,
    ]));

    Event::assertDispatched(ForumContentFlagged::class, static fn (ForumContentFlagged $event): bool => $event->flagId === $flagTwo->id
        && $event->reason === ForumFlagReason::Harassment
        && $event->quarantined === true);

    Event::fake(forumEventClasses());
    $ledger = app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
        'user_id' => 'direct-user',
        'actor_id' => 'direct-actor',
        'points' => 12,
        'action' => 'custom_bonus',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]));

    expect($ledger)->not->toBeNull();
    Event::assertDispatched(ForumReputationAwarded::class, static fn (ForumReputationAwarded $event): bool => $event->ledgerId === $ledger?->id
        && $event->userId === 'direct-user'
        && $event->actorId === 'direct-actor'
        && $event->points === 12
        && $event->action === 'custom_bonus'
        && $event->referenceType === 'post'
        && $event->referenceId === $post->id);
});

it('suppresses domain events when an enclosing transaction rolls back or when an action fails', function (): void {
    $channel = ForumChannel::factory()->create();
    $post = ForumPost::factory()->create(['author_id' => 'post-author']);
    $lockedThread = ForumThread::factory()->locked()->create();
    $lockedPost = $lockedThread->post()->firstOrFail();

    Event::fake(forumEventClasses());

    $rollbackCalls = [
        static fn (): mixed => app(SaveForumChannelAction::class)(ForumChannelInput::fromValidated(['name' => 'Rolled Back']), 'admin'),
        static fn (): mixed => app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
            'channel_id' => $channel->id,
            'author_id' => 'author-1',
            'title' => 'Rolled back thread',
            'body' => 'Body.',
        ])),
        static fn (): mixed => app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
            'user_id' => 'voter-1',
            'reactable_type' => 'post',
            'reactable_id' => $post->id,
            'type' => ForumReactionType::Like,
        ])),
        static fn (): mixed => app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
            'user_id' => 'user-1',
            'points' => 10,
            'action' => 'rolled_back_bonus',
        ])),
    ];

    foreach ($rollbackCalls as $call) {
        try {
            DB::transaction(static function () use ($call): void {
                $call();
                throw new RuntimeException('Force rollback');
            });
        } catch (RuntimeException) {
            // Expected rollback.
        }
    }

    foreach (forumEventClasses() as $eventClass) {
        Event::assertNotDispatched($eventClass);
    }

    try {
        app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
            'post_id' => $lockedPost->id,
            'author_id' => 'commenter',
            'body' => 'Locked comment.',
        ]));
    } catch (DomainException) {
        // Expected domain exception.
    }

    app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'dup-reporter',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ]));

    Event::fake(forumEventClasses());

    try {
        app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
            'user_id' => 'dup-reporter',
            'flaggable_type' => 'post',
            'flaggable_id' => $post->id,
            'reason' => ForumFlagReason::Spam,
        ]));
    } catch (DomainException) {
        // Expected duplicate flag exception.
    }

    foreach (forumEventClasses() as $eventClass) {
        Event::assertNotDispatched($eventClass);
    }
});

it('suppresses duplicate events on idempotent or no-op action calls', function (): void {
    $thread = ForumThread::factory()->create(['is_pinned' => true, 'is_locked' => true]);
    $thread->post()->firstOrFail()->update(['author_id' => 'thread-author']);
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'answer-author']);

    app(MarkBestAnswerAction::class)($thread, $answer, 'thread-author');

    Event::fake(forumEventClasses());

    app(MarkBestAnswerAction::class)($thread, $answer, 'thread-author');
    app(PinForumThreadAction::class)($thread, 'moderator', true);
    app(LockForumThreadAction::class)($thread, 'moderator', true);

    Event::assertNotDispatched(BestAnswerMarked::class);
    Event::assertNotDispatched(ForumThreadPinned::class);
    Event::assertNotDispatched(ForumThreadLocked::class);
    Event::assertNotDispatched(ForumReputationAwarded::class);

    config()->set('forum.reputation.enabled', false);
    app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'points' => 10,
        'action' => 'disabled_bonus',
    ]));

    config()->set('forum.reputation.enabled', true);
    config()->set('forum.reputation.daily_cap', 5);
    app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-user',
        'points' => 5,
        'action' => 'cap_fill',
    ]));

    Event::fake(forumEventClasses());

    $cappedOut = app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-user',
        'points' => 5,
        'action' => 'over_cap',
    ]));
    $nonPendingReversal = app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
        'user_id' => 'other-user',
        'actor_id' => 'voter-1',
        'points' => -5,
        'action' => 'like_removed',
        'reference_type' => 'post',
        'reference_id' => 999,
        'is_reversal' => true,
    ]));

    expect($cappedOut)->toBeNull()
        ->and($nonPendingReversal)->toBeNull();
    Event::assertNotDispatched(ForumReputationAwarded::class);
});
