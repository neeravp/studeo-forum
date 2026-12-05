<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Tests\Support\RecordingDenyAuthorizer;

it('creates an active answer, increments thread answers count and awards reputation', function (): void {
    $thread = ForumThread::factory()->create(['answers_count' => 0]);
    $action = app(CreateForumAnswerAction::class);

    $answer = $action(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
        'body' => 'Use earned value minus actual cost to compute CV.',
    ]));

    expect($answer)->toBeInstanceOf(ForumAnswer::class)
        ->and($answer->thread_id)->toBe($thread->id)
        ->and($answer->author_id)->toBe('answer-author')
        ->and($answer->status)->toBe(ForumPostStatus::Active)
        ->and($answer->approved_at)->not->toBeNull()
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1);

    forumDatabaseHas('forum_answers', [
        'id' => $answer->id,
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
    ]);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'answer-author',
        'points' => config('forum.reputation.points.answer_posted'),
        'action' => 'answer_posted',
        'reference_type' => 'answer',
        'reference_id' => $answer->id,
    ]);
});

it('places filtered answers in pending moderation without incrementing count or awarding reputation', function (): void {
    config()->set('forum.moderation.max_links_per_reply', 1);
    $thread = ForumThread::factory()->create(['answers_count' => 0]);
    $action = app(CreateForumAnswerAction::class);

    $profane = $action(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'profane-author',
        'body' => 'This contains scam links.',
    ]));

    $linkHeavy = $action(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'link-author',
        'body' => 'https://one.test https://two.test',
    ]));

    expect($profane->status)->toBe(ForumPostStatus::PendingModeration)
        ->and($profane->approved_at)->toBeNull()
        ->and($linkHeavy->status)->toBe(ForumPostStatus::PendingModeration)
        ->and($linkHeavy->approved_at)->toBeNull()
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0)
        ->and(ForumReputationLedger::query()->where('action', 'answer_posted')->count())->toBe(0);
});

it('rejects answers on missing or locked threads and from suspended users without changing counts', function (): void {
    $thread = ForumThread::factory()->locked()->create(['answers_count' => 0]);
    $openThread = ForumThread::factory()->create(['answers_count' => 0]);
    app(SuspendForumUserAction::class)(userId: 'suspended-answerer', reason: 'Repeated spam', actorId: 'moderator');
    $action = app(CreateForumAnswerAction::class);

    expect(fn () => $action(ForumAnswerInput::fromValidated([
        'thread_id' => 999999,
        'author_id' => 'answer-author',
        'body' => 'Missing thread answer.',
    ])))->toThrow(DomainException::class, 'Forum thread not found');

    expect(fn () => $action(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
        'body' => 'Locked thread answer.',
    ])))->toThrow(DomainException::class, 'This thread is locked');

    expect(fn () => $action(ForumAnswerInput::fromValidated([
        'thread_id' => $openThread->id,
        'author_id' => 'suspended-answerer',
        'body' => 'Suspended user answer.',
    ])))->toThrow(DomainException::class, 'currently suspended');

    expect(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0)
        ->and(ForumThread::findOrFail($openThread->id)->answers_count)->toBe(0)
        ->and(ForumAnswer::query()->count())->toBe(0);
});

it('fails closed when the host authorizer denies answer creation', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);
    $thread = ForumThread::factory()->create();

    expect(fn () => app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'user-1',
        'body' => 'Denied answer.',
    ])))->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(1)
        ->and($authorizer->contexts[0]->actorId)->toBe('user-1')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::AnswerCreate)
        ->and($authorizer->contexts[0]->subject)->toBe($thread->id)
        ->and(ForumAnswer::query()->count())->toBe(0);
});
