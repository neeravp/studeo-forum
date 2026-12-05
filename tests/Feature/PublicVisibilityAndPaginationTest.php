<?php

declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetChannelThreadsQuery;
use Studeo\Forum\Queries\GetPopularThreadsQuery;
use Studeo\Forum\Queries\GetRelatedThreadsQuery;
use Studeo\Forum\Queries\GetThreadBySlugQuery;
use Studeo\Forum\Queries\GetTrendingThreadsQuery;
use Studeo\Forum\Queries\SearchForumThreadsQuery;

it('excludes disabled channels, disabled threads and non-active root posts across public read queries', function (): void {
    $enabledChannel = ForumChannel::factory()->create(['is_enabled' => true]);
    $disabledChannel = ForumChannel::factory()->disabled()->create();
    $sharedTag = ForumTag::factory()->create(['name' => 'Visibility', 'slug' => 'visibility']);

    $visible = ForumThread::factory()->create([
        'channel_id' => $enabledChannel->id,
        'title' => 'Public visible visibility topic',
        'slug' => 'public-visible-topic',
        'views_count' => 50,
    ]);
    $visible->tags()->attach($sharedTag);
    $visible->post()->update(['likes_count' => 10, 'body' => 'Needle visible body.']);

    $disabledThread = ForumThread::factory()->disabled()->create([
        'channel_id' => $enabledChannel->id,
        'title' => 'Disabled thread needle',
        'slug' => 'disabled-thread-slug',
        'views_count' => 999,
    ]);
    $disabledThread->tags()->attach($sharedTag);
    $disabledThread->post()->update(['likes_count' => 999]);

    $disabledChannelThread = ForumThread::factory()->create([
        'channel_id' => $disabledChannel->id,
        'title' => 'Disabled channel needle',
        'slug' => 'disabled-channel-slug',
        'views_count' => 999,
    ]);
    $disabledChannelThread->tags()->attach($sharedTag);
    $disabledChannelThread->post()->update(['likes_count' => 999]);

    $pendingRootThread = ForumThread::factory()->create([
        'channel_id' => $enabledChannel->id,
        'title' => 'Pending root needle',
        'slug' => 'pending-root-slug',
        'views_count' => 999,
    ]);
    $pendingRootThread->tags()->attach($sharedTag);
    $pendingRootThread->post()->update(['status' => ForumPostStatus::PendingModeration->value, 'likes_count' => 999]);

    $quarantinedChildMatchThread = ForumThread::factory()->create([
        'channel_id' => $enabledChannel->id,
        'title' => 'Clean thread with quarantined child',
        'views_count' => 1,
        'created_at' => now()->subMinute(),
    ]);
    $quarantinedAnswer = ForumAnswer::factory()->flagged()->create([
        'thread_id' => $quarantinedChildMatchThread->id,
        'body' => 'Quarantined answer secretword',
    ]);
    ForumComment::factory()->forAnswer($quarantinedAnswer)->create([
        'post_id' => $quarantinedChildMatchThread->post()->firstOrFail()->id,
        'body' => 'Comment on quarantined answer secretcomment',
        'status' => ForumPostStatus::Active,
    ]);
    ForumComment::factory()->flagged()->create([
        'post_id' => $quarantinedChildMatchThread->post()->firstOrFail()->id,
        'body' => 'Quarantined direct comment directsecret',
    ]);

    $channelThreads = app(GetChannelThreadsQuery::class)();
    expect($channelThreads->pluck('id')->all())->toBe([$visible->id, $quarantinedChildMatchThread->id]);

    expect(app(GetPopularThreadsQuery::class)(limit: 10)->pluck('id')->all())->toBe([$visible->id, $quarantinedChildMatchThread->id])
        ->and(app(GetTrendingThreadsQuery::class)(limit: 10)->pluck('id')->all())->toBe([$visible->id, $quarantinedChildMatchThread->id])
        ->and(app(GetRelatedThreadsQuery::class)($visible, limit: 10)->pluck('id')->all())->toBe([$quarantinedChildMatchThread->id])
        ->and(app(SearchForumThreadsQuery::class)('needle')->pluck('id')->all())->toBe([$visible->id])
        ->and(app(SearchForumThreadsQuery::class)('secretword')->total())->toBe(0)
        ->and(app(SearchForumThreadsQuery::class)('secretcomment')->total())->toBe(0)
        ->and(app(SearchForumThreadsQuery::class)('directsecret')->total())->toBe(0)
        ->and(app(GetThreadBySlugQuery::class)('disabled-thread-slug'))->toBeNull()
        ->and(app(GetThreadBySlugQuery::class)('disabled-channel-slug'))->toBeNull()
        ->and(app(GetThreadBySlugQuery::class)('pending-root-slug'))->toBeNull()
        ->and(app(GetThreadBySlugQuery::class)('public-visible-topic'))->not->toBeNull();
});

it('paginates and sorts channel threads across latest, active, popular, unanswered and solved modes', function (): void {
    $channel = ForumChannel::factory()->create();

    $pinned = ForumThread::factory()->pinned()->create([
        'channel_id' => $channel->id,
        'created_at' => now()->subDays(5),
        'updated_at' => now()->subDays(5),
        'views_count' => 1,
    ]);
    $pinned->post()->update(['likes_count' => 1]);

    $recentActivityViaAnswer = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => now()->subDays(3),
        'updated_at' => now()->subDays(3),
        'views_count' => 10,
    ]);
    $recentActivityViaAnswer->post()->update(['likes_count' => 2]);
    $bestAnswer = ForumAnswer::factory()->create([
        'thread_id' => $recentActivityViaAnswer->id,
        'created_at' => now()->subMinute(),
    ]);
    $recentActivityViaAnswer->update(['best_answer_id' => $bestAnswer->id, 'answers_count' => 1]);

    $newestUnansweredPopular = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'created_at' => now()->subHours(2),
        'updated_at' => now()->subHours(2),
        'views_count' => 200,
    ]);
    $newestUnansweredPopular->post()->update(['likes_count' => 50]);

    $query = app(GetChannelThreadsQuery::class);

    $page1 = $query(channelId: $channel->id, sort: 'latest', perPage: 2, page: 1);
    $page2 = $query(channelId: $channel->id, sort: 'latest', perPage: 2, page: 2);
    expect($page1)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($page1->total())->toBe(3)
        ->and($page1->lastPage())->toBe(2)
        ->and($page1->pluck('id')->all())->toBe([$pinned->id, $newestUnansweredPopular->id])
        ->and($page2->pluck('id')->all())->toBe([$recentActivityViaAnswer->id]);

    expect($query(channelId: $channel->id, sort: 'active')->pluck('id')->all())
        ->toBe([$pinned->id, $recentActivityViaAnswer->id, $newestUnansweredPopular->id])
        ->and($query(channelId: $channel->id, sort: 'popular')->pluck('id')->all())
        ->toBe([$pinned->id, $newestUnansweredPopular->id, $recentActivityViaAnswer->id])
        ->and($query(channelId: $channel->id, sort: 'unanswered')->pluck('id')->all())
        ->toBe([$pinned->id, $newestUnansweredPopular->id])
        ->and($query(channelId: $channel->id, sort: 'solved')->pluck('id')->all())
        ->toBe([$recentActivityViaAnswer->id]);
});

it('forbids hidden N+1 root post queries and omits duplicate tags_list on ForumThreadData', function (): void {
    $thread = ForumThread::factory()->create();

    expect(fn () => ForumThreadData::fromModel($thread))
        ->toThrow(InvalidArgumentException::class, 'eager-loaded')
        ->and((new ReflectionClass(ForumThreadData::class))->hasProperty('tags_list'))->toBeFalse();
});
