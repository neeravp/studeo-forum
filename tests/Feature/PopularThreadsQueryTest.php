<?php

declare(strict_types=1);

use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetPopularThreadsQuery;

it('ranks popular threads by post likes and then views', function () {
    $channel = ForumChannel::factory()->create();
    $sameLikesLessViewed = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'views_count' => 10,
        'created_at' => now(),
    ]);
    $sameLikesMoreViewed = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'views_count' => 100,
        'created_at' => now()->subDay(),
    ]);
    $sameLikesMoreViewed->post()->update(['likes_count' => 10]);
    $mostLiked = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'views_count' => 1,
        'created_at' => now()->subDays(2),
    ]);
    $mostLiked->post()->update(['likes_count' => 20]);
    $sameLikesLessViewed->post()->update(['likes_count' => 10]);

    $results = app(GetPopularThreadsQuery::class)();

    expect($results->pluck('id')->all())->toBe([
        $mostLiked->id,
        $sameLikesMoreViewed->id,
        $sameLikesLessViewed->id,
    ]);
});

it('applies the popular-thread limit and returns thread data objects', function () {
    $channel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Performance']);
    $first = ForumThread::factory()->create(['channel_id' => $channel->id, 'views_count' => 50]);
    $first->post()->update(['likes_count' => 10]);
    $first->tags()->attach($tag);
    $second = ForumThread::factory()->create(['channel_id' => $channel->id, 'views_count' => 40]);
    $second->post()->update(['likes_count' => 9]);

    $results = app(GetPopularThreadsQuery::class)(limit: 1);

    expect($results)->toHaveCount(1)
        ->and($results->firstOrFail())->toBeInstanceOf(ForumThreadData::class)
        ->and($results->firstOrFail()->id)->toBe($first->id)
        ->and($results->firstOrFail()->views_count)->toBe(50)
        ->and($results->firstOrFail()->tags)->toBe(['Performance']);
});
