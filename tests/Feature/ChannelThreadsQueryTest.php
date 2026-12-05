<?php

declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetChannelThreadsQuery;

it('orders channel threads pinned first and then newest first', function (): void {
    $channel = ForumChannel::factory()->create();
    $old = ForumThread::factory()->create(['channel_id' => $channel->id, 'created_at' => now()->subDays(2)]);
    $pinned = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'is_pinned' => true,
        'created_at' => now()->subDay(),
    ]);
    $newest = ForumThread::factory()->create(['channel_id' => $channel->id, 'created_at' => now()]);

    $results = app(GetChannelThreadsQuery::class)(channelId: $channel->id);

    expect($results)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($results->pluck('id')->all())->toBe([$pinned->id, $newest->id, $old->id]);
});

it('filters threads by channel, tag, solved state and unanswered state', function (): void {
    $channel = ForumChannel::factory()->create();
    $otherChannel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Laravel', 'slug' => 'laravel']);
    $tagged = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $tagged->tags()->attach($tag);
    $questionCommentOnly = ForumThread::factory()->create(['channel_id' => $channel->id]);
    ForumComment::factory()->create(['post_id' => $questionCommentOnly->post()->firstOrFail()->id]);
    $otherChannelThread = ForumThread::factory()->create(['channel_id' => $otherChannel->id]);
    $answered = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $answered->id]);
    $answered->update(['best_answer_id' => $answer->id, 'answers_count' => 1]);

    $query = app(GetChannelThreadsQuery::class);

    $channelIds = $query(channelId: $channel->id)->pluck('id')->all();
    $unansweredIds = $query(status: 'unanswered')->pluck('id')->all();

    expect($channelIds)->toContain($tagged->id, $answered->id, $questionCommentOnly->id)
        ->and(in_array($otherChannelThread->id, $channelIds, true))->toBeFalse()
        ->and($query(tagSlug: 'laravel')->pluck('id')->all())->toBe([$tagged->id])
        ->and($query(status: 'solved')->pluck('id')->all())->toBe([$answered->id])
        ->and($unansweredIds)->toContain($tagged->id, $questionCommentOnly->id, $otherChannelThread->id)
        ->and(in_array($answered->id, $unansweredIds, true))->toBeFalse();
});

it('composes filters and applies pagination after ordering', function (): void {
    $channel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Planning', 'slug' => 'planning']);
    $older = ForumThread::factory()->create(['channel_id' => $channel->id, 'created_at' => now()->subDay()]);
    $newer = ForumThread::factory()->create(['channel_id' => $channel->id, 'created_at' => now()]);
    $older->tags()->attach($tag);
    $newer->tags()->attach($tag);

    $results = app(GetChannelThreadsQuery::class)(
        channelId: $channel->id,
        tagSlug: $tag->slug,
        perPage: 1,
        page: 1,
    );

    expect($results)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($results->total())->toBe(2)
        ->and($results->getCollection())->toHaveCount(1)
        ->and($results->getCollection()->firstOrFail()->id)->toBe($newer->id);
});

it('maps the eager-loaded thread graph to a serializable data object', function (): void {
    $channel = ForumChannel::factory()->create(['name' => 'Engineering']);
    $tag = ForumTag::factory()->create(['name' => 'Architecture', 'slug' => 'architecture']);
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'System boundaries',
        'slug' => 'system-boundaries',
        'answers_count' => 3,
    ]);
    $thread->tags()->attach($tag);
    $thread->post()->update([
        'author_id' => 'author-123',
        'body' => 'Describe the package boundary.',
        'likes_count' => 4,
        'dislikes_count' => 2,
    ]);

    $result = app(GetChannelThreadsQuery::class)(channelId: $channel->id)->getCollection()->firstOrFail();
    $array = $result->toArray();

    expect($result)->toBeInstanceOf(ForumThreadData::class)
        ->and($result->id)->toBe($thread->id)
        ->and($result->author_id)->toBe('author-123')
        ->and($result->body)->toBe('Describe the package boundary.')
        ->and($result->channel_name)->toBe('Engineering')
        ->and($result->tags)->toBe(['Architecture'])
        ->and($result->likes_count)->toBe(4)
        ->and($result->dislikes_count)->toBe(2)
        ->and($result->answers_count)->toBe(3)
        ->and($array['title'])->toBe('System boundaries')
        ->and($array['tags'])->toBe(['Architecture']);
});
