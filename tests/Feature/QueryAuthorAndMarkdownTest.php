<?php

declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetChannelThreadsQuery;
use Studeo\Forum\Queries\GetForumLeaderboardQuery;
use Studeo\Forum\Queries\GetPendingModerationQueueQuery;
use Studeo\Forum\Queries\GetPopularThreadsQuery;
use Studeo\Forum\Queries\GetRelatedThreadsQuery;
use Studeo\Forum\Queries\GetThreadBySlugQuery;
use Studeo\Forum\Queries\GetTrendingThreadsQuery;
use Studeo\Forum\Queries\SearchForumThreadsQuery;

it('hydrates batch-resolved authors once and renders sanitized markdown across all thread list queries', function (): void {
    $fake = new class implements ForumAuthorContract
    {
        public int $singleCalls = 0;

        public int $batchCalls = 0;

        /** @var list<list<string>> */
        public array $batches = [];

        /** @var array<string, ForumAuthorData> */
        public array $directory = [];

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            $this->singleCalls++;

            return $this->directory[$authorId] ?? null;
        }

        /**
         * @param  list<string>  $authorIds
         * @return array<string, ForumAuthorData>
         */
        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;
            $this->batches[] = $authorIds;

            $resolved = [];
            foreach ($authorIds as $authorId) {
                if (isset($this->directory[$authorId])) {
                    $resolved[$authorId] = $this->directory[$authorId];
                }
            }

            return $resolved;
        }

        /**
         * @return list<string>
         */
        public function firstBatch(): array
        {
            return $this->batches[0] ?? [];
        }

        public function resetCounts(): void
        {
            $this->singleCalls = 0;
            $this->batchCalls = 0;
            $this->batches = [];
        }
    };

    $fake->directory = [
        'author-1' => new ForumAuthorData(id: 'author-1', name: 'Alice', username: 'alice', avatar_url: 'https://example.com/alice.png'),
        'author-2' => new ForumAuthorData(id: 'author-2', name: 'Bob', username: 'bob'),
    ];

    app()->instance(ForumAuthorContract::class, $fake);

    $channel = ForumChannel::factory()->create();
    $markdown = 'See **details** and [docs](https://example.com) <script>alert(1)</script>';

    $anchor = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Alpha needle thread',
        'views_count' => 10,
        'created_at' => now()->subMinutes(10),
    ]);
    $anchor->post()->update(['author_id' => 'author-1', 'body' => $markdown, 'likes_count' => 50]);

    $t1 = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Beta needle thread',
        'views_count' => 5,
        'created_at' => now()->subMinutes(5),
    ]);
    $t1->post()->update(['author_id' => 'author-1', 'body' => $markdown, 'likes_count' => 40]);

    $t2 = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Gamma needle thread',
        'views_count' => 4,
        'created_at' => now()->subMinutes(3),
    ]);
    $t2->post()->update(['author_id' => 'author-2', 'body' => $markdown, 'likes_count' => 30]);

    $t3 = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Delta needle thread',
        'views_count' => 3,
        'created_at' => now()->subMinute(),
    ]);
    $t3->post()->update(['author_id' => 'missing-author', 'body' => $markdown, 'likes_count' => 20]);

    $queries = [
        fn () => app(GetChannelThreadsQuery::class)(channelId: $channel->id)->getCollection(),
        fn () => app(GetPopularThreadsQuery::class)(limit: 4),
        fn () => app(GetTrendingThreadsQuery::class)(limit: 4),
        fn () => app(GetRelatedThreadsQuery::class)($anchor, limit: 3),
        fn () => app(SearchForumThreadsQuery::class)('needle', perPage: 4)->getCollection(),
    ];

    foreach ($queries as $run) {
        $fake->resetCounts();

        $results = $run();

        expect($fake->batchCalls)->toBe(1)
            ->and($fake->singleCalls)->toBe(0);

        $batch = $fake->firstBatch();
        expect(count($batch))->toBe(count(array_unique($batch)));

        $byAuthor = $results->keyBy('author_id');
        expect($byAuthor->get('author-1')?->author?->username)->toBe('alice')
            ->and($byAuthor->get('author-2')?->author?->name)->toBe('Bob')
            ->and($byAuthor->get('missing-author')?->author)->toBeNull();

        foreach ($results as $item) {
            expect($item->body)->toBe($markdown)
                ->and($item->body_html)
                ->toContain('<strong>details</strong>')
                ->toContain('<a rel="nofollow ugc noopener noreferrer" href="https://example.com">docs</a>')
                ->toContain('&lt;script&gt;')
                ->not()->toContain('<script');
        }
    }
});

it('hydrates author and renders markdown in GetThreadBySlugQuery, GetPendingModerationQueueQuery, and GetForumLeaderboardQuery', function (): void {
    $fake = new class implements ForumAuthorContract
    {
        public int $singleCalls = 0;

        public int $batchCalls = 0;

        /** @var list<list<string>> */
        public array $batches = [];

        /** @var array<string, ForumAuthorData> */
        public array $directory = [];

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            $this->singleCalls++;

            return $this->directory[$authorId] ?? null;
        }

        /**
         * @param  list<string>  $authorIds
         * @return array<string, ForumAuthorData>
         */
        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;
            $this->batches[] = $authorIds;

            $resolved = [];
            foreach ($authorIds as $authorId) {
                if (isset($this->directory[$authorId])) {
                    $resolved[$authorId] = $this->directory[$authorId];
                }
            }

            return $resolved;
        }

        /**
         * @return list<string>
         */
        public function firstBatch(): array
        {
            return $this->batches[0] ?? [];
        }

        public function resetCounts(): void
        {
            $this->singleCalls = 0;
            $this->batchCalls = 0;
            $this->batches = [];
        }
    };

    $fake->directory = [
        'author-known' => new ForumAuthorData(id: 'author-known', name: 'Known Author', username: 'known', avatar_url: 'https://example.com/k.png'),
    ];

    app()->instance(ForumAuthorContract::class, $fake);

    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'slug-check']);
    $thread->post()->update([
        'author_id' => 'author-known',
        'body' => 'Read [ext](https://example.org) and <script>x</script>',
    ]);

    $slugResult = app(GetThreadBySlugQuery::class)('slug-check');

    expect($fake->batchCalls)->toBe(1)
        ->and($fake->singleCalls)->toBe(0)
        ->and($slugResult?->question->author?->name)->toBe('Known Author')
        ->and($slugResult?->question->body)->toBe('Read [ext](https://example.org) and <script>x</script>')
        ->and($slugResult?->question->body_html)
        ->toContain('rel="nofollow ugc noopener noreferrer"')
        ->toContain('&lt;script&gt;')
        ->not()->toContain('<script');

    ForumPost::factory()->pending()->create([
        'author_id' => 'author-known',
        'body' => 'Pending **post** <script>bad</script>',
    ]);
    ForumPost::factory()->flagged()->create([
        'author_id' => 'author-known',
        'body' => 'Duplicate author pending [site](https://example.com)',
    ]);
    ForumPost::factory()->pending()->create([
        'author_id' => 'author-unknown',
        'body' => 'Unknown author pending',
    ]);

    $fake->resetCounts();
    $pending = app(GetPendingModerationQueueQuery::class)(perPage: 10);

    expect($pending)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($fake->batchCalls)->toBe(1)
        ->and($fake->singleCalls)->toBe(0)
        ->and(count($fake->firstBatch()))->toBe(2)
        ->and($pending->getCollection()->firstWhere('author_id', 'author-known')?->author?->username)->toBe('known')
        ->and($pending->getCollection()->firstWhere('author_id', 'author-unknown')?->author)->toBeNull()
        ->and($pending->getCollection()->firstWhere('author_id', 'author-known')?->body_html)->not()->toContain('<script');

    ForumReputationLedger::factory()->create(['user_id' => 'author-known', 'points' => 50]);
    ForumReputationLedger::factory()->create(['user_id' => 'author-unknown', 'points' => 25]);

    $fake->resetCounts();
    $leaderboard = app(GetForumLeaderboardQuery::class)();

    expect($fake->batchCalls)->toBe(1)
        ->and($fake->singleCalls)->toBe(0)
        ->and($fake->firstBatch())->toBe(['author-known', 'author-unknown'])
        ->and($leaderboard->firstWhere('user_id', 'author-known')?->author?->name)->toBe('Known Author')
        ->and($leaderboard->firstWhere('user_id', 'author-unknown')?->author)->toBeNull();
});

it('skips batch author resolution when query results are empty and defaults safely when unbound', function (): void {
    $fake = new class implements ForumAuthorContract
    {
        public int $calls = 0;

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            $this->calls++;

            return null;
        }

        /**
         * @param  list<string>  $authorIds
         * @return array<string, ForumAuthorData>
         */
        public function resolveAuthors(array $authorIds): array
        {
            $this->calls++;

            return [];
        }
    };

    app()->instance(ForumAuthorContract::class, $fake);

    $channel = ForumChannel::factory()->create();
    $solo = ForumThread::factory()->create(['channel_id' => $channel->id]);

    expect(app(GetChannelThreadsQuery::class)(channelId: $channel->id + 999)->getCollection())->toBeEmpty()
        ->and(app(GetPopularThreadsQuery::class)(limit: 5)->count())->toBe(1);

    $fake->calls = 0;
    ForumThread::query()->delete();

    expect(app(GetChannelThreadsQuery::class)()->getCollection())->toBeEmpty()
        ->and(app(GetPopularThreadsQuery::class)())->toBeEmpty()
        ->and(app(GetTrendingThreadsQuery::class)())->toBeEmpty()
        ->and(app(GetRelatedThreadsQuery::class)($solo))->toBeEmpty()
        ->and(app(SearchForumThreadsQuery::class)('anything')->getCollection())->toBeEmpty()
        ->and(app(GetThreadBySlugQuery::class)('missing-slug'))->toBeNull()
        ->and(app(GetPendingModerationQueueQuery::class)()->getCollection())->toBeEmpty()
        ->and(app(GetForumLeaderboardQuery::class)())->toBeEmpty()
        ->and($fake->calls)->toBe(0);

    $freshChannel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $freshChannel->id]);
    $thread->post()->update(['body' => '**Markdown** <script>xss</script>']);

    app()->offsetUnset(ForumAuthorContract::class);
    (new ForumServiceProvider(app()))->register();
    $dto = app(GetChannelThreadsQuery::class)(channelId: $freshChannel->id)->getCollection()->firstOrFail();

    expect($dto->author)->toBeNull()
        ->and($dto->body_html)->toContain('<strong>Markdown</strong>', '&lt;script&gt;')
        ->not()->toContain('<script');
});
