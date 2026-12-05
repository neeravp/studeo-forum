<?php

declare(strict_types=1);

use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetRelatedThreadsQuery;

it('returns related threads from the same channel or shared tags', function () {
    $channel = ForumChannel::factory()->create();
    $otherChannel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Architecture']);
    $current = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $current->tags()->attach($tag);
    $sameChannel = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => now()->subDay(),
    ]);
    $sharedTag = ForumThread::factory()->create([
        'channel_id' => $otherChannel->id,
        'created_at' => now(),
    ]);
    $sharedTag->tags()->attach($tag);
    $unrelated = ForumThread::factory()->create(['channel_id' => $otherChannel->id]);

    $results = app(GetRelatedThreadsQuery::class)($current);

    $ids = $results->pluck('id')->all();

    expect($ids)->toContain($sameChannel->id, $sharedTag->id)
        ->and($ids)->not->toContain($current->id)
        ->and($ids)->not->toContain($unrelated->id);
});

it('orders related threads newest first and applies the limit', function () {
    $channel = ForumChannel::factory()->create();
    $current = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $older = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => now()->subDay(),
    ]);
    $newer = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => now(),
    ]);

    $results = app(GetRelatedThreadsQuery::class)($current, limit: 1);

    expect($results)->toHaveCount(1)
        ->and($results->firstOrFail()->id)->toBe($newer->id)
        ->and($results->pluck('id')->all())->not->toContain($older->id);
});

it('maps related threads to data objects with loaded tags', function () {
    $channel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Testing']);
    $current = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $current->tags()->attach($tag);
    $related = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $related->tags()->attach($tag);

    $result = app(GetRelatedThreadsQuery::class)($current)->firstOrFail();

    expect($result)->toBeInstanceOf(ForumThreadData::class)
        ->and($result->tags)->toBe(['Testing'])
        ->and($result->channel_name)->toBe($channel->name);
});
