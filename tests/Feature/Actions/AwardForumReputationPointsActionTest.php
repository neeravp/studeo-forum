<?php

declare(strict_types=1);

use Studeo\Forum\Actions\AwardForumReputationPointsAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumReputationLedger;

it('uses the configured amount for a named reputation event', function () {
    config(['forum.reputation.points.thread_created' => 37]);

    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => ForumChannel::factory()->create()->id,
        'author_id' => 'configured-author',
        'title' => 'Configured reputation amount',
        'body' => 'The event amount comes from configuration.',
    ]));

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'configured-author',
        'points' => 37,
        'action' => 'thread_created',
        'reference_id' => $thread->id,
    ]);
});

it('enforces the configured daily cap while allowing uncapped reversals', function () {
    config(['forum.reputation.daily_cap' => 50]);
    $action = app(AwardForumReputationPointsAction::class);

    $first = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'points' => 40,
        'action' => 'first_award',
    ]));
    $second = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'points' => 20,
        'action' => 'second_award',
    ]));
    $reversal = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'points' => -100,
        'action' => 'correction',
    ]));

    expect($first?->points)->toBe(40)
        ->and($second?->points)->toBe(10)
        ->and($reversal?->points)->toBe(-100);
});

it('does not write reputation entries when the feature is disabled', function () {
    config(['forum.reputation.enabled' => false]);
    $action = app(AwardForumReputationPointsAction::class);

    $positive = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'disabled-author',
        'points' => 20,
        'action' => 'disabled_positive',
    ]));
    $negative = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'disabled-author',
        'points' => -20,
        'action' => 'disabled_negative',
    ]));

    expect($positive)->toBeNull()
        ->and($negative)->toBeNull()
        ->and(ForumReputationLedger::query()->count())->toBe(0);
});

it('records an identical referenced transition only once', function () {
    $action = app(AwardForumReputationPointsAction::class);
    $data = ForumReputationPointInput::fromValidated([
        'user_id' => 'duplicate-author',
        'points' => 25,
        'action' => 'best_answer_marked',
        'reference_type' => 'comment',
        'reference_id' => 123,
    ]);

    $first = $action($data);
    $duplicate = $action($data);

    expect($first)->not->toBeNull()
        ->and($duplicate)->toBeNull()
        ->and(ForumReputationLedger::query()->count())->toBe(1);
});

it('tracks repeatable transition pairs per actor_id so multiple voters award points and re-likes restore points', function (): void {
    $action = app(AwardForumReputationPointsAction::class);

    $voterOneFirst = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 42,
    ]));
    $voterTwoFirst = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'actor_id' => 'voter-2',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 42,
    ]));
    $voterOneDuplicate = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 42,
    ]));

    expect($voterOneFirst?->points)->toBe(5)
        ->and($voterOneFirst?->actor_id)->toBe('voter-1')
        ->and($voterTwoFirst?->points)->toBe(5)
        ->and($voterTwoFirst?->actor_id)->toBe('voter-2')
        ->and($voterOneDuplicate)->toBeNull();

    $voterOneUnlike = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'actor_id' => 'voter-1',
        'points' => -5,
        'action' => 'like_removed',
        'reference_type' => 'post',
        'reference_id' => 42,
        'is_reversal' => true,
    ]));
    $voterOneUnlikeDuplicate = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'actor_id' => 'voter-1',
        'points' => -5,
        'action' => 'like_removed',
        'reference_type' => 'post',
        'reference_id' => 42,
        'is_reversal' => true,
    ]));
    $voterOneRelike = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 42,
    ]));

    expect($voterOneUnlike?->points)->toBe(-5)
        ->and($voterOneUnlikeDuplicate)->toBeNull()
        ->and($voterOneRelike?->points)->toBe(5)
        ->and((int) ForumReputationLedger::query()->user('post-author')->sum('points'))->toBe(10);
});

it('reverses exact capped awards and skips reversals when the original award was capped to zero', function (): void {
    config(['forum.reputation.daily_cap' => 10]);
    $action = app(AwardForumReputationPointsAction::class);

    $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'points' => 8,
        'action' => 'seed_bonus',
    ]));

    $partialLike = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 99,
    ]));
    $zeroCappedLike = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'actor_id' => 'voter-2',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 99,
    ]));

    expect($partialLike?->points)->toBe(2)
        ->and($zeroCappedLike)->toBeNull();

    $reverseZeroCapped = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'actor_id' => 'voter-2',
        'points' => -5,
        'action' => 'like_removed',
        'reference_type' => 'post',
        'reference_id' => 99,
        'is_reversal' => true,
    ]));
    $reversePartial = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-author',
        'actor_id' => 'voter-1',
        'points' => -5,
        'action' => 'like_removed',
        'reference_type' => 'post',
        'reference_id' => 99,
        'is_reversal' => true,
    ]));

    expect($reverseZeroCapped)->toBeNull()
        ->and($reversePartial?->points)->toBe(-2)
        ->and((int) ForumReputationLedger::query()->user('capped-author')->sum('points'))->toBe(8);

    $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-voter',
        'points' => 10,
        'action' => 'voter_seed',
    ]));
    $cappedLikeGiven = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-voter',
        'actor_id' => 'capped-voter',
        'points' => 1,
        'action' => 'like_given',
        'reference_type' => 'post',
        'reference_id' => 99,
    ]));
    $reverseCappedLikeGiven = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-voter',
        'actor_id' => 'capped-voter',
        'points' => -1,
        'action' => 'like_given_removed',
        'reference_type' => 'post',
        'reference_id' => 99,
        'is_reversal' => true,
    ]));

    expect($cappedLikeGiven)->toBeNull()
        ->and($reverseCappedLikeGiven)->toBeNull()
        ->and((int) ForumReputationLedger::query()->user('capped-voter')->sum('points'))->toBe(10);
});

it('bypasses daily_cap for positive reversals and excludes reversals from daily cap consumption', function (): void {
    config(['forum.reputation.daily_cap' => 10]);
    $action = app(AwardForumReputationPointsAction::class);

    $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'author-at-cap',
        'points' => 10,
        'action' => 'seed_at_cap',
    ]));
    $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'author-at-cap',
        'actor_id' => 'voter-1',
        'points' => -2,
        'action' => 'dislike_received',
        'reference_type' => 'post',
        'reference_id' => 50,
    ]));
    $positiveReversalAtCap = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'author-at-cap',
        'actor_id' => 'voter-1',
        'points' => 2,
        'action' => 'dislike_removed',
        'reference_type' => 'post',
        'reference_id' => 50,
        'is_reversal' => true,
    ]));

    expect($positiveReversalAtCap?->points)->toBe(2)
        ->and((int) ForumReputationLedger::query()->user('author-at-cap')->sum('points'))->toBe(10);

    $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'author-near-cap',
        'points' => 8,
        'action' => 'seed_near_cap',
    ]));
    $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'author-near-cap',
        'actor_id' => 'voter-1',
        'points' => -2,
        'action' => 'dislike_received',
        'reference_type' => 'post',
        'reference_id' => 51,
    ]));
    $nearCapReversal = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'author-near-cap',
        'actor_id' => 'voter-1',
        'points' => 2,
        'action' => 'dislike_removed',
        'reference_type' => 'post',
        'reference_id' => 51,
        'is_reversal' => true,
    ]));
    $subsequentLike = $action(ForumReputationPointInput::fromValidated([
        'user_id' => 'author-near-cap',
        'actor_id' => 'voter-2',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => 51,
    ]));

    expect($nearCapReversal?->points)->toBe(2)
        ->and($subsequentLike?->points)->toBe(2)
        ->and((int) ForumReputationLedger::query()->user('author-near-cap')->sum('points'))->toBe(10);
});
