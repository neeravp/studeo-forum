<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Studeo\Forum\Actions\AwardForumReputationPointsAction;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\DeleteForumAnswerAction;
use Studeo\Forum\Actions\DeleteForumCommentAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Actions\UnmarkBestAnswerAction;
use Studeo\Forum\Actions\UnsuspendForumUserAction;
use Studeo\Forum\Actions\UpdateForumAnswerAction;
use Studeo\Forum\Actions\UpdateForumCommentAction;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Events\BestAnswerUnmarked;
use Studeo\Forum\Events\ForumAnswerDeleted;
use Studeo\Forum\Events\ForumAnswerUpdated;
use Studeo\Forum\Events\ForumCommentDeleted;
use Studeo\Forum\Events\ForumCommentUpdated;
use Studeo\Forum\Events\ForumReputationAwarded;
use Studeo\Forum\Events\ForumUserUnsuspended;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\InvalidBestAnswerException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Exceptions\UserSuspendedException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Models\ForumUserSuspension;

it('updates an answer preserving authorship and re-filtering active edits into moderation', function (): void {
    $thread = ForumThread::factory()->create(['answers_count' => 0]);
    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
        'body' => 'Original answer body.',
    ]));

    Event::fake([ForumAnswerUpdated::class]);
    $updated = app(UpdateForumAnswerAction::class)($answer, 'Updated clean answer body.', 'moderator-1');

    expect($updated->body)->toBe('Updated clean answer body.')
        ->and($updated->author_id)->toBe('answer-author')
        ->and($updated->status)->toBe(ForumPostStatus::Active)
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1);
    Event::assertDispatched(ForumAnswerUpdated::class, static fn (ForumAnswerUpdated $e): bool => $e->answerId === $answer->id
        && $e->threadId === $thread->id
        && $e->actorId === 'moderator-1'
        && $e->status === ForumPostStatus::Active);

    $quarantined = app(UpdateForumAnswerAction::class)($updated, 'Edited to include casino spam.', 'answer-author');
    expect($quarantined->status)->toBe(ForumPostStatus::PendingModeration)
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0);

    $stillPending = app(UpdateForumAnswerAction::class)($quarantined, 'Cleaned up pending body.', 'answer-author');
    expect($stillPending->status)->toBe(ForumPostStatus::PendingModeration)
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0);
});

it('rejects updating answers on locked threads or by suspended users', function (): void {
    $thread = ForumThread::factory()->create(['is_locked' => false]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'answer-author']);
    app(SuspendForumUserAction::class)('suspended-editor', 'Spam', 'mod');

    $update = app(UpdateForumAnswerAction::class);

    expect(fn () => $update($answer, 'Blocked edit.', 'suspended-editor'))
        ->toThrow(UserSuspendedException::class);

    $thread->update(['is_locked' => true]);

    expect(fn () => $update($answer->refresh(), 'Locked edit.', 'answer-author'))
        ->toThrow(ThreadLockedException::class);
});

it('deletes an answer, clears best answer, decrements count and reverses awarded reputation', function (): void {
    $thread = ForumThread::factory()->create(['answers_count' => 0]);
    $thread->post()->firstOrFail()->update(['author_id' => 'thread-author']);
    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
        'body' => 'Accepted answer to delete.',
    ]));
    $answerComment = ForumComment::factory()->forAnswer($answer)->create(['post_id' => $thread->post()->firstOrFail()->id]);
    app(MarkBestAnswerAction::class)($thread, $answer, 'thread-author');

    $pendingAnswer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'pending-author',
        'body' => 'Contains viagra spam.',
    ]));

    Event::fake([ForumAnswerDeleted::class, ForumReputationAwarded::class]);
    $deleted = app(DeleteForumAnswerAction::class)($answer, 'moderator-1');

    expect($deleted)->toBeTrue()
        ->and(ForumAnswer::find($answer->id))->toBeNull()
        ->and(ForumComment::find($answerComment->id))->toBeNull()
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0)
        ->and(ForumThread::findOrFail($thread->id)->best_answer_id)->toBeNull()
        ->and((int) ForumReputationLedger::query()->user('answer-author')->sum('points'))->toBe(0);

    Event::assertDispatched(ForumAnswerDeleted::class, static fn (ForumAnswerDeleted $e): bool => $e->answerId === $answer->id
        && $e->threadId === $thread->id
        && $e->authorId === 'answer-author'
        && $e->actorId === 'moderator-1');

    app(DeleteForumAnswerAction::class)($pendingAnswer, 'moderator-1');
    expect(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0)
        ->and(ForumReputationLedger::query()->user('pending-author')->count())->toBe(0);
});

it('reverses exact capped answer_posted reputation when deleting a partially capped answer', function (): void {
    config(['forum.reputation.daily_cap' => 20]);
    $thread = ForumThread::factory()->create(['answers_count' => 0]);

    app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-answerer',
        'points' => 15,
        'action' => 'seed_bonus',
    ]));

    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'capped-answerer',
        'body' => 'Partially capped answer.',
    ]));

    expect((int) ForumReputationLedger::query()->user('capped-answerer')->sum('points'))->toBe(20);

    app(DeleteForumAnswerAction::class)($answer, 'moderator-1');

    expect((int) ForumReputationLedger::query()->user('capped-answerer')->sum('points'))->toBe(15);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'capped-answerer',
        'points' => -5,
        'action' => 'answer_deleted',
        'reference_type' => 'answer',
        'reference_id' => $answer->id,
    ]);
});

it('updates and deletes question and answer comments maintaining active counters only', function (): void {
    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);

    $commentAction = app(CreateForumCommentAction::class);
    $qComment = $commentAction(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'q-commenter',
        'body' => 'Initial question comment.',
    ]));
    $aComment = $commentAction(ForumCommentInput::fromValidated([
        'answer_id' => $answer->id,
        'author_id' => 'a-commenter',
        'body' => 'Initial answer comment.',
    ]));
    $pendingComment = $commentAction(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'p-commenter',
        'body' => 'Contains scam content.',
    ]));

    Event::fake([ForumCommentUpdated::class]);
    $edited = app(UpdateForumCommentAction::class)($qComment, 'Clarified question comment.', 'moderator');
    expect($edited->body)->toBe('Clarified question comment.')
        ->and($edited->author_id)->toBe('q-commenter')
        ->and($edited->status)->toBe(ForumPostStatus::Active)
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(1);
    Event::assertDispatched(ForumCommentUpdated::class, static fn (ForumCommentUpdated $e): bool => $e->commentId === $qComment->id
        && $e->postId === $post->id
        && $e->answerId === null
        && $e->actorId === 'moderator'
        && $e->status === ForumPostStatus::Active);

    $quarantined = app(UpdateForumCommentAction::class)($aComment, 'Edited with viagra spam.', 'a-commenter');
    expect($quarantined->status)->toBe(ForumPostStatus::PendingModeration)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(0);

    $stillPending = app(UpdateForumCommentAction::class)($pendingComment, 'Clean edit on pending comment.', 'p-commenter');
    expect($stillPending->status)->toBe(ForumPostStatus::PendingModeration);

    Event::fake([ForumCommentDeleted::class]);

    expect(app(DeleteForumCommentAction::class)($edited, 'q-commenter'))->toBeTrue()
        ->and(ForumComment::find($edited->id))->toBeNull()
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(0);
    Event::assertDispatched(ForumCommentDeleted::class, static fn (ForumCommentDeleted $e): bool => $e->commentId === $qComment->id
        && $e->postId === $post->id
        && $e->answerId === null
        && $e->authorId === 'q-commenter'
        && $e->actorId === 'q-commenter');

    app(DeleteForumCommentAction::class)($quarantined, 'moderator');
    expect(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(0);
});

it('rejects updating comments on locked threads or by suspended users', function (): void {
    $post = ForumPost::factory()->create();
    $comment = ForumComment::factory()->create(['post_id' => $post->id, 'author_id' => 'comment-author']);
    app(SuspendForumUserAction::class)('suspended-comment-editor', 'Spam', 'mod');

    $update = app(UpdateForumCommentAction::class);

    expect(fn () => $update($comment, 'Blocked edit.', 'suspended-comment-editor'))
        ->toThrow(UserSuspendedException::class);

    $post->thread()->update(['is_locked' => true]);

    expect(fn () => $update($comment->refresh(), 'Locked edit.', 'comment-author'))
        ->toThrow(ThreadLockedException::class);
});

it('unmarks best answer, reverses points idempotently, and guards thread ownership', function (): void {
    $thread = ForumThread::factory()->create();
    $thread->post()->firstOrFail()->update(['author_id' => 'thread-author']);
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'answer-author']);
    $selfAnswer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'thread-author']);

    app(MarkBestAnswerAction::class)($thread, $answer, 'thread-author');

    expect(fn () => app(UnmarkBestAnswerAction::class)($thread, 'other-user'))
        ->toThrow(InvalidBestAnswerException::class);

    Event::fake([BestAnswerUnmarked::class]);
    $unmarked = app(UnmarkBestAnswerAction::class)($thread, 'thread-author');

    expect($unmarked->best_answer_id)->toBeNull()
        ->and((int) ForumReputationLedger::query()->user('answer-author')->sum('points'))->toBe(0);
    Event::assertDispatched(BestAnswerUnmarked::class, static fn (BestAnswerUnmarked $e): bool => $e->threadId === $thread->id
        && $e->previousAnswerId === $answer->id
        && $e->actorId === 'thread-author');

    Event::fake([BestAnswerUnmarked::class]);
    $idempotent = app(UnmarkBestAnswerAction::class)($unmarked, 'thread-author');
    expect($idempotent->best_answer_id)->toBeNull();
    Event::assertNotDispatched(BestAnswerUnmarked::class);

    app(MarkBestAnswerAction::class)($thread, $selfAnswer, 'thread-author');
    app(UnmarkBestAnswerAction::class)($thread->refresh(), 'thread-author');
    expect($thread->fresh()?->best_answer_id)->toBeNull()
        ->and(ForumReputationLedger::query()->user('thread-author')->where('action', 'best_answer_unmarked')->exists())->toBeFalse();

    $orphanThread = ForumThread::factory()->create();
    $orphanThread->post()->delete();
    expect(fn () => app(UnmarkBestAnswerAction::class)($orphanThread, 'thread-author'))
        ->toThrow(ForumContentNotFoundException::class);
});

it('unsuspends active users idempotently and restores posting access', function (): void {
    $post = ForumPost::factory()->create();
    app(SuspendForumUserAction::class)('bad-user', 'Abuse', 'mod-1');

    expect(fn () => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'bad-user',
        'body' => 'Blocked while suspended.',
    ])))->toThrow(UserSuspendedException::class);

    Event::fake([ForumUserUnsuspended::class]);
    expect(app(UnsuspendForumUserAction::class)('bad-user', 'mod-2'))->toBeTrue()
        ->and(ForumUserSuspension::query()->where('user_id', 'bad-user')->active()->exists())->toBeFalse();
    Event::assertDispatched(ForumUserUnsuspended::class, static fn (ForumUserUnsuspended $e): bool => $e->userId === 'bad-user'
        && $e->actorId === 'mod-2');

    Event::fake([ForumUserUnsuspended::class]);
    expect(app(UnsuspendForumUserAction::class)('bad-user', 'mod-2'))->toBeFalse();
    Event::assertNotDispatched(ForumUserUnsuspended::class);

    ForumUserSuspension::factory()->create([
        'user_id' => 'expired-user',
        'suspended_until' => now()->subMinute(),
    ]);
    expect(app(UnsuspendForumUserAction::class)('expired-user', 'mod-2'))->toBeFalse();

    $comment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'bad-user',
        'body' => 'Allowed again.',
    ]));
    expect($comment->author_id)->toBe('bad-user');
});
