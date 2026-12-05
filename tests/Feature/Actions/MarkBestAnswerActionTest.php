<?php

declare(strict_types=1);

use Studeo\Forum\Actions\AwardForumReputationPointsAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;

it('marks and switches the best answer with configured reputation transitions', function (): void {
    $thread = createThreadForBestAnswerTests('thread-author');
    $first = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'first-author']);
    $second = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'second-author']);
    $action = app(MarkBestAnswerAction::class);

    $marked = $action($thread, $first, 'thread-author');

    expect($marked->best_answer_id)->toBe($first->id)
        ->and($marked->bestAnswer()->firstOrFail())->toBeInstanceOf(ForumAnswer::class)
        ->and($marked->bestAnswer()->firstOrFail()->id)->toBe($first->id);

    $switched = $action($thread, $second, 'thread-author');

    expect($switched->best_answer_id)->toBe($second->id)
        ->and($switched->bestAnswer()->firstOrFail()->id)->toBe($second->id);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'first-author',
        'actor_id' => 'thread-author',
        'points' => config('forum.reputation.points.best_answer_marked'),
        'action' => 'best_answer_marked',
        'reference_type' => 'answer',
        'reference_id' => $first->id,
    ]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'first-author',
        'actor_id' => 'thread-author',
        'points' => -config('forum.reputation.points.best_answer_marked'),
        'action' => 'best_answer_unmarked',
        'reference_type' => 'answer',
        'reference_id' => $first->id,
    ]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'second-author',
        'actor_id' => 'thread-author',
        'points' => config('forum.reputation.points.best_answer_marked'),
        'action' => 'best_answer_marked',
        'reference_type' => 'answer',
        'reference_id' => $second->id,
    ]);

    expect(ForumReputationLedger::query()->count())->toBe(4);
});

it('is idempotent when re-marking the same best answer and awards zero self-acceptance reputation', function (): void {
    $thread = createThreadForBestAnswerTests('thread-author');
    $otherAnswer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'other-author']);
    $selfAnswer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'thread-author']);
    $action = app(MarkBestAnswerAction::class);

    $action($thread, $otherAnswer, 'thread-author');
    $action($thread, $otherAnswer, 'thread-author');

    expect(ForumReputationLedger::query()->where('user_id', 'other-author')->count())->toBe(1)
        ->and(ForumReputationLedger::query()->where('action', 'best_answer_unmarked')->count())->toBe(0);

    $action($thread, $selfAnswer, 'thread-author');

    expect($thread->fresh()?->best_answer_id)->toBe($selfAnswer->id)
        ->and(ForumReputationLedger::query()->where('user_id', 'thread-author')->where('action', 'best_answer_marked')->exists())->toBeFalse();

    $action($thread, $otherAnswer, 'thread-author');

    expect(ForumReputationLedger::query()->where('user_id', 'thread-author')->where('action', 'best_answer_unmarked')->exists())->toBeFalse()
        ->and(ForumReputationLedger::query()->where('user_id', 'other-author')->count())->toBe(3)
        ->and((int) ForumReputationLedger::query()->user('other-author')->sum('points'))->toBe((int) config('forum.reputation.points.best_answer_marked'));
});

it('reverses exact capped points when unmarking a partially daily-capped best answer', function (): void {
    config(['forum.reputation.daily_cap' => 30]);
    $thread = createThreadForBestAnswerTests('thread-author');
    $first = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'first-author']);
    $second = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'second-author']);

    app(AwardForumReputationPointsAction::class)(ForumReputationPointInput::fromValidated([
        'user_id' => 'first-author',
        'points' => 20,
        'action' => 'seed_bonus',
    ]));

    $action = app(MarkBestAnswerAction::class);
    $action($thread, $first, 'thread-author');
    $action($thread, $second, 'thread-author');

    expect((int) ForumReputationLedger::query()->user('first-author')->sum('points'))->toBe(20);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'first-author',
        'actor_id' => 'thread-author',
        'points' => -10,
        'action' => 'best_answer_unmarked',
        'reference_type' => 'answer',
        'reference_id' => $first->id,
    ]);
});

it('requires the thread author and an active answer from the same thread, and nullifies on answer delete', function (): void {
    $thread = createThreadForBestAnswerTests('thread-author');
    $otherThread = createThreadForBestAnswerTests('other-author');
    $ownAnswer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'answer-author']);
    $pendingAnswer = ForumAnswer::factory()->pending()->create(['thread_id' => $thread->id, 'author_id' => 'pending-author']);
    $foreignAnswer = ForumAnswer::factory()->create(['thread_id' => $otherThread->id, 'author_id' => 'foreign-author']);
    $action = app(MarkBestAnswerAction::class);

    expect(fn () => $action($thread, $ownAnswer, 'not-the-author'))
        ->toThrow(DomainException::class, 'Only the thread author');

    expect(fn () => $action($thread, $foreignAnswer, 'thread-author'))
        ->toThrow(DomainException::class, 'does not belong to this thread');

    expect(fn () => $action($thread, $pendingAnswer, 'thread-author'))
        ->toThrow(DomainException::class, 'Only active answers');

    expect($thread->fresh()?->best_answer_id)->toBeNull()
        ->and(ForumReputationLedger::query()->count())->toBe(2);

    $action($thread, $ownAnswer, 'thread-author');
    expect($thread->fresh()?->best_answer_id)->toBe($ownAnswer->id);

    $ownAnswer->delete();

    expect($thread->fresh()?->best_answer_id)->toBeNull();
});

function createThreadForBestAnswerTests(string $authorId): ForumThread
{
    return app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => ForumChannel::factory()->create()->id,
        'author_id' => $authorId,
        'title' => 'Thread for best-answer testing',
        'body' => 'Root post body for best-answer testing.',
    ]));
}
