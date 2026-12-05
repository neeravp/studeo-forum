<?php

declare(strict_types=1);

use Carbon\Carbon;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetTrendingThreadsQuery;

it('ranks recent threads by configured gravity score and excludes older candidates', function () {
    $now = Carbon::parse('2026-10-29 12:00:00');
    Carbon::setTestNow($now);
    config()->set('forum.search.trending_gravity_decay', 1.5);
    config()->set('forum.search.popular_views_weight', 0.1);
    $channel = ForumChannel::factory()->create();

    $highEngagement = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subDays(2),
        'views_count' => 0,
    ]);
    $highEngagement->post()->update(['likes_count' => 1000, 'comments_count' => 0]);

    $recent = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subHour(),
        'views_count' => 100,
    ]);
    $recent->post()->update(['likes_count' => 5, 'comments_count' => 1]);

    $old = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subDays(31),
        'views_count' => 1000,
    ]);
    $old->post()->update(['likes_count' => 1000]);

    try {
        $results = app(GetTrendingThreadsQuery::class)();

        expect($results->pluck('id')->all())->toBe([$highEngagement->id, $recent->id])
            ->and($results->pluck('id')->all())->not->toContain($old->id);
    } finally {
        Carbon::setTestNow();
    }
});

it('uses configured view weight and applies the trending limit', function () {
    $now = Carbon::parse('2026-10-29 12:00:00');
    Carbon::setTestNow($now);
    config()->set('forum.search.trending_gravity_decay', 1.5);
    config()->set('forum.search.popular_views_weight', 5.0);
    $channel = ForumChannel::factory()->create();

    $viewHeavy = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subDay(),
        'views_count' => 300,
    ]);
    $viewHeavy->post()->update(['likes_count' => 1, 'comments_count' => 0]);

    $engagementHeavy = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subHour(),
        'views_count' => 0,
    ]);
    $engagementHeavy->post()->update(['likes_count' => 20, 'comments_count' => 0]);

    try {
        $results = app(GetTrendingThreadsQuery::class)(limit: 1);

        expect($results)->toHaveCount(1)
            ->and($results->firstOrFail()->id)->toBe($viewHeavy->id);
    } finally {
        Carbon::setTestNow();
    }
});

it('returns trending thread data with loaded tags', function () {
    $now = Carbon::parse('2026-10-29 12:00:00');
    Carbon::setTestNow($now);
    $channel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Discovery']);
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subHour(),
    ]);
    $thread->tags()->attach($tag);

    try {
        $result = app(GetTrendingThreadsQuery::class)()->firstOrFail();

        expect($result)->toBeInstanceOf(ForumThreadData::class)
            ->and($result->channel_name)->toBe($channel->name)
            ->and($result->tags)->toBe(['Discovery']);
    } finally {
        Carbon::setTestNow();
    }
});

it('decays older threads relative to newer threads with positive Carbon v3 age difference', function (): void {
    $now = Carbon::parse('2026-10-29 12:00:00');
    Carbon::setTestNow($now);
    config()->set('forum.search.trending_gravity_decay', 1.5);
    config()->set('forum.search.popular_views_weight', 0.1);
    $channel = ForumChannel::factory()->create();

    $olderSameLikes = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subDays(2),
        'views_count' => 0,
    ]);
    $olderSameLikes->post()->update(['likes_count' => 10, 'comments_count' => 0]);

    $newerSameLikes = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => $now->copy()->subHour(),
        'views_count' => 0,
    ]);
    $newerSameLikes->post()->update(['likes_count' => 10, 'comments_count' => 0]);

    try {
        $results = app(GetTrendingThreadsQuery::class)();

        expect($results->pluck('id')->all())->toBe([$newerSameLikes->id, $olderSameLikes->id]);
    } finally {
        Carbon::setTestNow();
    }
});
