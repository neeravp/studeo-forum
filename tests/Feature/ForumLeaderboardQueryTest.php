<?php

declare(strict_types=1);

use Carbon\Carbon;
use Studeo\Forum\Data\ForumLeaderboardData;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Queries\GetForumLeaderboardQuery;

it('aggregates leaderboard points and activity by period', function () {
    $now = Carbon::parse('2026-10-29 12:00:00');
    Carbon::setTestNow($now);
    ForumReputationLedger::factory()->create(['user_id' => 'alice', 'points' => 100, 'created_at' => $now->copy()->subDays(2)]);
    ForumReputationLedger::factory()->create(['user_id' => 'alice', 'points' => 50, 'created_at' => $now->copy()->subDays(8)]);
    ForumReputationLedger::factory()->create(['user_id' => 'bob', 'points' => 120, 'created_at' => $now->copy()->subDays(3)]);
    ForumReputationLedger::factory()->create(['user_id' => 'carol', 'points' => 200, 'created_at' => $now->copy()->subDays(40)]);

    try {
        $query = app(GetForumLeaderboardQuery::class);
        $week = $query(period: 'week');
        $month = $query(period: 'month');
        $allTime = $query(period: 'all_time');

        expect($week->pluck('user_id')->all())->toBe(['bob', 'alice'])
            ->and($week->firstOrFail()->total_points)->toBe(120)
            ->and($week->firstOrFail()->activity_count)->toBe(1)
            ->and($month->pluck('user_id')->all())->toBe(['alice', 'bob'])
            ->and($month->firstOrFail()->total_points)->toBe(150)
            ->and($allTime->pluck('user_id')->all())->toBe(['carol', 'alice', 'bob']);
    } finally {
        Carbon::setTestNow();
    }
});

it('applies leaderboard limits and returns data objects', function () {
    ForumReputationLedger::factory()->create(['user_id' => 'first', 'points' => 300]);
    ForumReputationLedger::factory()->create(['user_id' => 'second', 'points' => 200]);

    $results = app(GetForumLeaderboardQuery::class)(limit: 1);

    expect($results)->toHaveCount(1)
        ->and($results->firstOrFail())->toBeInstanceOf(ForumLeaderboardData::class)
        ->and($results->firstOrFail()->user_id)->toBe('first')
        ->and($results->firstOrFail()->total_points)->toBe(300)
        ->and($results->firstOrFail()->activity_count)->toBe(1);
});
