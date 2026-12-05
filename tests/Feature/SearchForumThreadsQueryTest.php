<?php

declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\SearchForumThreadsQuery;

it('searches thread title, root body, answers, comments and tags case-insensitively', function (): void {
    $channel = ForumChannel::factory()->create();
    $titleMatch = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Distributed Systems Review',
    ]);
    $bodyMatch = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $bodyMatch->post()->update(['body' => 'Explain eventual consistency in practice.']);
    $answerMatch = ForumThread::factory()->create(['channel_id' => $channel->id]);
    ForumAnswer::factory()->create([
        'thread_id' => $answerMatch->id,
        'body' => 'Strong consistency avoids stale reads.',
    ]);
    $commentMatch = ForumThread::factory()->create(['channel_id' => $channel->id]);
    ForumComment::factory()->create([
        'post_id' => $commentMatch->post()->firstOrFail()->id,
        'body' => 'The consistency model needs a concrete example.',
    ]);
    $tagMatch = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $tag = ForumTag::factory()->create(['name' => 'Consistency']);
    $tagMatch->tags()->attach($tag);
    $unrelated = ForumThread::factory()->create(['channel_id' => $channel->id, 'title' => 'Database indexes']);

    $query = app(SearchForumThreadsQuery::class);

    $ids = $query('  CONSISTENCY  ')->pluck('id')->all();

    expect($ids)->toContain($bodyMatch->id, $answerMatch->id, $commentMatch->id, $tagMatch->id)
        ->and(in_array($titleMatch->id, $ids, true))->toBeFalse()
        ->and(in_array($unrelated->id, $ids, true))->toBeFalse();
});

it('orders search results newest first and applies pagination', function (): void {
    $channel = ForumChannel::factory()->create();
    $older = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Searchable older thread',
        'created_at' => now()->subDay(),
    ]);
    $newer = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Searchable newer thread',
        'created_at' => now(),
    ]);

    $results = app(SearchForumThreadsQuery::class)('searchable', perPage: 1, page: 1);

    expect($results)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($results->total())->toBe(2)
        ->and($results->getCollection())->toHaveCount(1)
        ->and($results->getCollection()->firstOrFail()->id)->toBe($newer->id)
        ->and($results->pluck('id')->all())->not->toContain($older->id);
});

it('maps search results to thread data with loaded tags', function (): void {
    $channel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Observability']);
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Observability patterns',
    ]);
    $thread->tags()->attach($tag);

    $result = app(SearchForumThreadsQuery::class)('observability')->getCollection()->firstOrFail();

    expect($result)->toBeInstanceOf(ForumThreadData::class)
        ->and($result->tags)->toBe(['Observability'])
        ->and($result->channel_name)->toBe($channel->name);
});
