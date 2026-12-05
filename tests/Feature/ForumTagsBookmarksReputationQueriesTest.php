<?php

declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumBookmarkData;
use Studeo\Forum\Data\ForumChannelData;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumReputationEntryData;
use Studeo\Forum\Data\ForumTagData;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetForumChannelsQuery;
use Studeo\Forum\Queries\GetForumTagsQuery;
use Studeo\Forum\Queries\GetUserBookmarksQuery;
use Studeo\Forum\Queries\GetUserReputationHistoryQuery;

it('returns enabled channels ordered pinned-first with visible thread counts and optional disabled inclusion', function (): void {
    $orderedLate = ForumChannel::factory()->create(['name' => 'Zeta', 'order' => 1, 'is_pinned' => false, 'is_enabled' => true]);
    $pinnedLateOrder = ForumChannel::factory()->pinned()->create(['name' => 'Pinned', 'order' => 9, 'is_pinned' => true, 'is_enabled' => true]);
    $disabled = ForumChannel::factory()->disabled()->create(['name' => 'Disabled', 'order' => 0]);

    ForumThread::factory()->create(['channel_id' => $orderedLate->id, 'is_enabled' => true]);
    ForumThread::factory()->disabled()->create(['channel_id' => $orderedLate->id]);
    $pendingThread = ForumThread::factory()->create(['channel_id' => $orderedLate->id, 'is_enabled' => true]);
    $pendingThread->post()->update(['status' => ForumPostStatus::PendingModeration->value]);

    $publicChannels = app(GetForumChannelsQuery::class)();

    expect($publicChannels)->toBeInstanceOf(Collection::class)
        ->and($publicChannels->pluck('id')->all())->toBe([$pinnedLateOrder->id, $orderedLate->id])
        ->and($publicChannels->first())->toBeInstanceOf(ForumChannelData::class)
        ->and($publicChannels->first()?->is_pinned)->toBeTrue()
        ->and($publicChannels->first()?->is_enabled)->toBeTrue()
        ->and($publicChannels->last()?->threads_count)->toBe(1);

    $allChannels = app(GetForumChannelsQuery::class)(includeDisabled: true);
    expect($allChannels->pluck('id')->all())->toContain($disabled->id);
});

it('returns forum tags ordered by publicly visible thread counts with optional limit', function (): void {
    $enabledChannel = ForumChannel::factory()->create();
    $disabledChannel = ForumChannel::factory()->disabled()->create();

    $popularTag = ForumTag::factory()->create(['name' => 'Laravel', 'slug' => 'laravel']);
    $singleTag = ForumTag::factory()->create(['name' => 'Alpha', 'slug' => 'alpha']);
    $hiddenOnlyTag = ForumTag::factory()->create(['name' => 'Beta', 'slug' => 'beta']);

    $t1 = ForumThread::factory()->create(['channel_id' => $enabledChannel->id]);
    $t2 = ForumThread::factory()->create(['channel_id' => $enabledChannel->id]);
    $disabledThread = ForumThread::factory()->disabled()->create(['channel_id' => $enabledChannel->id]);
    $disabledChannelThread = ForumThread::factory()->create(['channel_id' => $disabledChannel->id]);

    $t1->tags()->attach([$popularTag->id, $singleTag->id]);
    $t2->tags()->attach($popularTag->id);
    $disabledThread->tags()->attach($hiddenOnlyTag->id);
    $disabledChannelThread->tags()->attach($hiddenOnlyTag->id);

    $tags = app(GetForumTagsQuery::class)();

    expect($tags)->toHaveCount(3)
        ->and($tags->first())->toBeInstanceOf(ForumTagData::class)
        ->and($tags->pluck('slug')->all())->toBe(['laravel', 'alpha', 'beta'])
        ->and($tags->pluck('threads_count')->all())->toBe([2, 1, 0]);

    $limited = app(GetForumTagsQuery::class)(limit: 2);
    expect($limited)->toHaveCount(2)
        ->and($limited->pluck('slug')->all())->toBe(['laravel', 'alpha']);
});

it('returns paginated user bookmarks for visible active content with batch authors and rendered markdown', function (): void {
    $fake = new class implements ForumAuthorContract
    {
        public int $batchCalls = 0;

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            return null;
        }

        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;

            $out = [];
            foreach ($authorIds as $id) {
                $out[$id] = new ForumAuthorData(id: $id, name: "User {$id}");
            }

            return $out;
        }
    };
    app()->instance(ForumAuthorContract::class, $fake);

    $channel = ForumChannel::factory()->create();
    $disabledChannel = ForumChannel::factory()->disabled()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'title' => 'Bookmarked Thread', 'slug' => 'bookmarked-thread']);
    $post = $thread->post()->firstOrFail();
    $post->update(['author_id' => 'post-author', 'body' => 'Post **body**']);
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'answer-author', 'body' => 'Answer **body**']);
    $comment = ForumComment::factory()->create(['post_id' => $post->id, 'author_id' => 'comment-author', 'body' => 'Comment **body**']);

    $hiddenThread = ForumThread::factory()->disabled()->create(['channel_id' => $channel->id]);
    $hiddenPost = $hiddenThread->post()->firstOrFail();
    $disabledChannelThread = ForumThread::factory()->create(['channel_id' => $disabledChannel->id]);
    $disabledChannelPost = $disabledChannelThread->post()->firstOrFail();
    $pendingAnswer = ForumAnswer::factory()->pending()->create(['thread_id' => $thread->id]);

    $react = app(ToggleForumReactionAction::class);
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => ForumReactionType::Like]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => ForumReactionType::Bookmark]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'answer', 'reactable_id' => $answer->id, 'type' => ForumReactionType::Bookmark]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'comment', 'reactable_id' => $comment->id, 'type' => ForumReactionType::Bookmark]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $hiddenPost->id, 'type' => ForumReactionType::Bookmark]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $disabledChannelPost->id, 'type' => ForumReactionType::Bookmark]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'answer', 'reactable_id' => $pendingAnswer->id, 'type' => ForumReactionType::Bookmark]));

    $page1 = app(GetUserBookmarksQuery::class)('viewer-1', perPage: 2, page: 1);

    expect($page1)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($page1->total())->toBe(3)
        ->and($page1->lastPage())->toBe(2)
        ->and($page1->count())->toBe(2)
        ->and($fake->batchCalls)->toBe(1);

    $items = [...$page1->items(), ...app(GetUserBookmarksQuery::class)('viewer-1', perPage: 2, page: 2)->items()];
    $byType = collect($items)->keyBy('reactable_type');

    expect($byType->get('post'))->toBeInstanceOf(ForumBookmarkData::class)
        ->and($byType->get('post')?->thread_slug)->toBe('bookmarked-thread')
        ->and($byType->get('post')?->body_html)->toContain('<p>Post <strong>body</strong></p>')
        ->and($byType->get('post')?->author?->name)->toBe('User post-author')
        ->and($byType->get('answer')?->body_html)->toContain('<p>Answer <strong>body</strong></p>')
        ->and($byType->get('comment')?->body_html)->toContain('Comment <strong>body</strong>')->not()->toContain('<p>');
});

it('returns paginated user reputation history newest first with single-batch actor resolution', function (): void {
    $fake = new class implements ForumAuthorContract
    {
        public int $batchCalls = 0;

        /** @var list<list<string>> */
        public array $batches = [];

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            return null;
        }

        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;
            $this->batches[] = $authorIds;

            $out = [];
            foreach ($authorIds as $id) {
                $out[$id] = new ForumAuthorData(id: $id, name: "Actor {$id}");
            }

            return $out;
        }
    };
    app()->instance(ForumAuthorContract::class, $fake);

    $first = ForumReputationLedger::factory()->create([
        'user_id' => 'target-user',
        'actor_id' => null,
        'points' => 20,
        'action' => 'thread_created',
        'created_at' => now()->subMinutes(10),
    ]);
    $second = ForumReputationLedger::factory()->create([
        'user_id' => 'target-user',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'created_at' => now()->subMinutes(5),
    ]);
    ForumReputationLedger::factory()->create(['user_id' => 'other-user', 'points' => 100]);

    $page1 = app(GetUserReputationHistoryQuery::class)('target-user', perPage: 1, page: 1);
    expect($page1)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($page1->total())->toBe(2)
        ->and($fake->batchCalls)->toBe(1)
        ->and($fake->batches[0])->toBe(['voter-1']);

    $entry = $page1->items()[0];
    expect($entry)->toBeInstanceOf(ForumReputationEntryData::class)
        ->and($entry->id)->toBe($second->id)
        ->and($entry->actor?->name)->toBe('Actor voter-1');

    $fake->batchCalls = 0;
    $page2 = app(GetUserReputationHistoryQuery::class)('target-user', perPage: 1, page: 2);
    expect($fake->batchCalls)->toBe(0)
        ->and($page2->items()[0]->id)->toBe($first->id)
        ->and($page2->items()[0]->actor)->toBeNull();
});
