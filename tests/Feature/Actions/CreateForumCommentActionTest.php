<?php

declare(strict_types=1);

use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;

it('creates flat comments on questions and answers and increments only the matching counter', function (): void {
    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);
    $action = app(CreateForumCommentAction::class);

    $questionComment = $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'question-commenter',
        'body' => 'Can you share the input schedule table?',
    ]));

    $answerCommentViaAnswerId = $action(ForumCommentInput::fromValidated([
        'answer_id' => $answer->id,
        'author_id' => 'answer-commenter',
        'body' => '@question-commenter Confirmed, CV stays negative here.',
    ]));

    $answerCommentViaBoth = $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'answer_id' => $answer->id,
        'author_id' => 'second-commenter',
        'body' => 'Agreed with this worked formula.',
    ]));

    expect($questionComment)->toBeInstanceOf(ForumComment::class)
        ->and($questionComment->post_id)->toBe($post->id)
        ->and($questionComment->answer_id)->toBeNull()
        ->and($questionComment->status)->toBe(ForumPostStatus::Active)
        ->and($questionComment->approved_at)->not->toBeNull()
        ->and($answerCommentViaAnswerId->post_id)->toBe($post->id)
        ->and($answerCommentViaAnswerId->answer_id)->toBe($answer->id)
        ->and($answerCommentViaBoth->answer_id)->toBe($answer->id)
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(2);

    forumDatabaseHas('forum_comments', [
        'id' => $answerCommentViaAnswerId->id,
        'post_id' => $post->id,
        'answer_id' => $answer->id,
        'author_id' => 'answer-commenter',
    ]);
});

it('does not increment comments count when a comment is placed in pending moderation', function (): void {
    config()->set('forum.moderation.max_links_per_reply', 1);
    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);
    $action = app(CreateForumCommentAction::class);

    $pendingQuestionComment = $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'spam-commenter',
        'body' => 'Buy cheap viagra here.',
    ]));

    $pendingAnswerComment = $action(ForumCommentInput::fromValidated([
        'answer_id' => $answer->id,
        'author_id' => 'link-commenter',
        'body' => 'https://one.test https://two.test',
    ]));

    expect($pendingQuestionComment->status)->toBe(ForumPostStatus::PendingModeration)
        ->and($pendingQuestionComment->approved_at)->toBeNull()
        ->and($pendingAnswerComment->status)->toBe(ForumPostStatus::PendingModeration)
        ->and($pendingAnswerComment->approved_at)->toBeNull()
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(0)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(0);
});

it('rejects comments with missing or mismatched targets, locked threads or suspended users', function (): void {
    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();
    $otherThread = ForumThread::factory()->create();
    $foreignAnswer = ForumAnswer::factory()->create(['thread_id' => $otherThread->id]);
    $action = app(CreateForumCommentAction::class);

    expect(fn () => $action(ForumCommentInput::fromValidated([
        'author_id' => 'commenter',
        'body' => 'No target provided.',
    ])))->toThrow(DomainException::class);

    expect(fn () => $action(ForumCommentInput::fromValidated([
        'post_id' => 999999,
        'author_id' => 'commenter',
        'body' => 'Missing post target.',
    ])))->toThrow(DomainException::class, 'Forum post not found');

    expect(fn () => $action(ForumCommentInput::fromValidated([
        'answer_id' => 999999,
        'author_id' => 'commenter',
        'body' => 'Missing answer target.',
    ])))->toThrow(DomainException::class, 'Forum answer not found');

    expect(fn () => $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'answer_id' => $foreignAnswer->id,
        'author_id' => 'commenter',
        'body' => 'Mismatched thread target.',
    ])))->toThrow(DomainException::class);

    $thread->update(['is_locked' => true]);

    expect(fn () => $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'locked-author',
        'body' => 'This comment must be rejected.',
    ])))->toThrow(DomainException::class, 'This thread is locked');

    $openPost = ForumPost::factory()->create(['comments_count' => 0]);
    app(SuspendForumUserAction::class)(userId: 'suspended-author', reason: 'Repeated spam violations', actorId: 'moderator');

    expect(fn () => $action(ForumCommentInput::fromValidated([
        'post_id' => $openPost->id,
        'author_id' => 'suspended-author',
        'body' => 'This comment must be rejected.',
    ])))->toThrow(DomainException::class, 'Your account is currently suspended');

    expect(ForumPost::findOrFail($post->id)->comments_count)->toBe(0)
        ->and(ForumPost::findOrFail($openPost->id)->comments_count)->toBe(0);
});
