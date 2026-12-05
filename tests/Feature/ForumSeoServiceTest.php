<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumSlugRedirectData;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumSeoService;
use Studeo\Seo\Contracts\OgImageDriver;
use Studeo\Seo\Data\SeoMetaData;
use Studeo\Seo\Data\ShareCardData;
use Studeo\Seo\Data\ShareCardImageData;
use Studeo\Seo\Enums\RobotsDirective;
use Studeo\Seo\Services\OgImageGenerator;

afterEach(function (): void {
    config()->set('forum.screens.prefix', '/forum');
    config()->set('forum.guest_access.allow_reading', true);
    config()->set('forum.seo.base_url', null);
    config()->set('forum.seo.site_name', null);
    config()->set('forum.seo.brand_name', null);
    config()->set('forum.seo.theme', null);
    config()->set('forum.seo.accent_color', null);
    config()->set('forum.seo.fallback_image_url', null);
    config()->set('forum.seo.twitter_site', null);
    config()->set('seo.base_url', null);
    config()->set('seo.site_name', null);
    config()->set('seo.og_images.card.fallback_image_url', null);
});

it('normalizes canonical thread URLs and share URLs with base URL, screen prefix, tracking params, and fragments', function (): void {
    config()->set('app.url', 'https://app.example.test');
    config()->set('seo.base_url', 'https://seo.example.test');
    config()->set('forum.seo.base_url', 'https://forum.example.test/community-root');
    config()->set('forum.screens.prefix', '/community');

    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'earned-value-basics']);
    $service = app(ForumSeoService::class);

    $canonical = $service->canonicalThreadUrl(
        $thread,
        ['utm_source' => 'newsletter', 'fbclid' => 'abc', 'gclid' => 'xyz', 'ref' => 'home', 'answer_sort' => 'newest'],
    );
    $shareAnswer = $service->threadShareUrl(
        $thread,
        answerId: 42,
        query: ['utm_medium' => 'social', 'answer_sort' => 'oldest'],
    );
    $shareComment = $service->threadShareUrl($thread->slug, commentId: 99);

    expect($canonical)->toBe('https://forum.example.test/community-root/community/threads/earned-value-basics')
        ->and($shareAnswer)->toBe('https://forum.example.test/community-root/community/threads/earned-value-basics#answer-42')
        ->and($shareComment)->toBe('https://forum.example.test/community-root/community/threads/earned-value-basics#comment-99');

    config()->set('forum.seo.base_url', null);
    expect($service->canonicalThreadUrl($thread->slug))->toBe('https://seo.example.test/community/threads/earned-value-basics');

    config()->set('seo.base_url', null);
    config()->set('forum.screens.prefix', '/');
    expect($service->canonicalThreadUrl($thread->slug))->toBe('https://app.example.test/threads/earned-value-basics');
});

it('builds public thread SeoMetaData with QAPage JSON-LD, BreadcrumbList, XSS-safe serialization, and single-batch author hydration', function (): void {
    config()->set('app.url', 'https://example.test');
    config()->set('forum.seo.site_name', 'Studeo Forum');
    config()->set('forum.seo.twitter_site', '@studeoforum');

    $fakeAuthors = new class implements ForumAuthorContract
    {
        public int $singleCalls = 0;

        public int $batchCalls = 0;

        /** @var list<list<string>> */
        public array $batches = [];

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            $this->singleCalls++;

            return null;
        }

        /**
         * @param  list<string>  $authorIds
         * @return array<string, ForumAuthorData>
         */
        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;
            $this->batches[] = $authorIds;

            $map = [
                'q-author' => new ForumAuthorData(id: 'q-author', name: 'Alice <Admin>', username: 'alice'),
                'a1-author' => new ForumAuthorData(id: 'a1-author', name: 'Bob Mentor', username: 'bob'),
                'a2-author' => new ForumAuthorData(id: 'a2-author', name: 'Carol Helper', username: 'carol'),
                'pending-author' => new ForumAuthorData(id: 'pending-author', name: 'Pending Person', username: 'pending'),
            ];

            $resolved = [];
            foreach ($authorIds as $id) {
                if (isset($map[$id])) {
                    $resolved[$id] = $map[$id];
                }
            }

            return $resolved;
        }
    };
    app()->instance(ForumAuthorContract::class, $fakeAuthors);

    $channel = ForumChannel::factory()->create(['name' => 'PMP Study', 'slug' => 'pmp-study']);
    $tag = ForumTag::factory()->create(['name' => 'EVM', 'slug' => 'evm']);
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'How to calculate CPI <script>alert(1)</script>',
        'slug' => 'calculate-cpi',
    ]);
    $thread->tags()->attach($tag->id);
    $thread->post()->firstOrFail()->update([
        'author_id' => 'q-author',
        'body' => "# Heading\n\nUse **CPI = EV / AC**.\n\n```php\n\$cpi = 1;\n```\n\nCheck [guide](https://example.test/guide).",
        'likes_count' => 12,
        'status' => ForumPostStatus::Active,
    ]);

    $accepted = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'author_id' => 'a1-author',
        'body' => '**Accepted** answer with `EV / AC` formula.',
        'likes_count' => 25,
        'status' => ForumPostStatus::Active,
    ]);
    $suggested = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'author_id' => 'a2-author',
        'body' => 'Alternative explanation using ratios.',
        'likes_count' => 8,
        'status' => ForumPostStatus::Active,
    ]);
    ForumAnswer::factory()->pending()->create([
        'thread_id' => $thread->id,
        'author_id' => 'pending-author',
        'body' => 'Pending answer must not leak',
        'likes_count' => 99,
    ]);
    ForumAnswer::factory()->flagged()->create([
        'thread_id' => $thread->id,
        'author_id' => 'pending-author',
        'body' => 'Flagged answer must not leak',
    ]);
    $thread->update(['best_answer_id' => $accepted->id, 'answers_count' => 2]);
    $thread->refresh();

    $service = app(ForumSeoService::class);
    $meta = $service->forThread($thread);
    $jsonLdText = $service->serializeJsonLd($meta);

    expect($meta)->toBeInstanceOf(SeoMetaData::class)
        ->and($meta->isPublic)->toBeTrue()
        ->and($meta->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($meta->canonicalUrl)->toBe('https://example.test/forum/threads/calculate-cpi')
        ->and($meta->title)->toBe('How to calculate CPI <script>alert(1)</script>')
        ->and($meta->description)->toContain('Use CPI = EV / AC.', 'Check guide.')
        ->and($meta->description)->not->toContain('```', '**')
        ->and($meta->openGraph?->type)->toBe('article')
        ->and($meta->openGraph?->siteName)->toBe('Studeo Forum')
        ->and($meta->openGraph?->articleTags)->toBe(['EVM'])
        ->and($meta->twitter?->card)->toBe('summary')
        ->and($meta->twitter?->site)->toBe('@studeoforum')
        ->and($fakeAuthors->singleCalls)->toBe(0)
        ->and($fakeAuthors->batchCalls)->toBe(1)
        ->and($fakeAuthors->batches[0])->not->toContain('pending-author');

    expect($meta->jsonLd)->toHaveCount(2);
    $qa = $meta->jsonLd[0];
    $breadcrumbs = $meta->jsonLd[1];

    expect($qa['@type'])->toBe('QAPage')
        ->and($qa['mainEntity']['@type'])->toBe('Question')
        ->and($qa['mainEntity']['upvoteCount'])->toBe(12)
        ->and($qa['mainEntity']['answerCount'])->toBe(2)
        ->and($qa['mainEntity']['author']['name'])->toBe('Alice <Admin>')
        ->and($qa['mainEntity']['author'])->not->toHaveKey('email')
        ->and($qa['mainEntity']['acceptedAnswer']['url'])->toBe("https://example.test/forum/threads/calculate-cpi#answer-{$accepted->id}")
        ->and($qa['mainEntity']['acceptedAnswer']['upvoteCount'])->toBe(25)
        ->and($qa['mainEntity']['suggestedAnswer'])->toHaveCount(1)
        ->and($qa['mainEntity']['suggestedAnswer'][0]['url'])->toBe("https://example.test/forum/threads/calculate-cpi#answer-{$suggested->id}")
        ->and($breadcrumbs['@type'])->toBe('BreadcrumbList')
        ->and($breadcrumbs['itemListElement'])->toHaveCount(3)
        ->and($jsonLdText)->toBeString()
        ->and($jsonLdText)->toContain('\u003Cscript\u003E')
        ->and($jsonLdText)->not->toContain('<script>');
});

it('builds root, answer deep-link, and comment deep-link share cards and fails closed on invalid targets', function (): void {
    config()->set('app.url', 'https://example.test');
    config()->set('forum.seo.brand_name', 'Studeo Community');
    config()->set('forum.seo.theme', 'light');
    config()->set('forum.seo.accent_color', '#2563eb');

    app()->instance(ForumAuthorContract::class, new class implements ForumAuthorContract
    {
        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            return null;
        }

        public function resolveAuthors(array $authorIds): array
        {
            return [
                'q-author' => new ForumAuthorData(id: 'q-author', name: 'Question Author', username: 'qauthor'),
                'a-author' => new ForumAuthorData(id: 'a-author', name: 'Answer Author', username: 'aauthor'),
                'c-author' => new ForumAuthorData(id: 'c-author', name: 'Comment Author', username: 'cauthor'),
            ];
        }
    });

    $channel = ForumChannel::factory()->create(['name' => 'General', 'slug' => 'general']);
    $tag = ForumTag::factory()->create(['name' => 'Architecture', 'slug' => 'architecture']);
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Share card thread',
        'slug' => 'share-card-thread',
        'answers_count' => 1,
        'views_count' => 88,
    ]);
    $thread->tags()->attach($tag->id);
    $post = $thread->post()->firstOrFail();
    $post->update(['author_id' => 'q-author', 'body' => 'Root **question** summary.', 'likes_count' => 7]);

    $answer = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'author_id' => 'a-author',
        'body' => 'Deep linked **answer** body.',
    ]);
    $comment = ForumComment::factory()->create([
        'post_id' => $post->id,
        'answer_id' => null,
        'author_id' => 'c-author',
        'body' => 'Deep linked inline comment.',
    ]);
    $pendingAnswer = ForumAnswer::factory()->pending()->create(['thread_id' => $thread->id, 'body' => 'Hidden pending']);
    $foreignThread = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $foreignAnswer = ForumAnswer::factory()->create(['thread_id' => $foreignThread->id, 'body' => 'Foreign answer']);

    $thread->refresh();
    $service = app(ForumSeoService::class);

    $rootCard = $service->forThreadShareCard($thread);
    $answerCard = $service->forThreadShareCard($thread, answerId: $answer->id);
    $commentCard = $service->forThreadShareCard($thread, commentId: $comment->id);
    $pendingCard = $service->forThreadShareCard($thread, answerId: $pendingAnswer->id);
    $foreignCard = $service->forThreadShareCard($thread, answerId: $foreignAnswer->id);

    expect($rootCard)->toBeInstanceOf(ShareCardData::class)
        ->and($rootCard->isPublic)->toBeTrue()
        ->and($rootCard->canonicalUrl)->toBe('https://example.test/forum/threads/share-card-thread')
        ->and($rootCard->shareUrl)->toBe('https://example.test/forum/threads/share-card-thread')
        ->and($rootCard->eyebrow)->toBe('General')
        ->and($rootCard->excerpt)->toBe('Root question summary.')
        ->and($rootCard->author?->name)->toBe('Question Author')
        ->and($rootCard->tags)->toBe(['Architecture'])
        ->and($rootCard->stats)->toBe(['answers' => 1, 'likes' => 7, 'views' => 88])
        ->and($rootCard->imagePayload)->toBeInstanceOf(ShareCardImageData::class)
        ->and($rootCard->imagePayload?->brandName)->toBe('Studeo Community')
        ->and($rootCard->imagePayload?->theme)->toBe('light')
        ->and($rootCard->imagePayload?->accentColor)->toBe('#2563eb')
        ->and($answerCard->isPublic)->toBeTrue()
        ->and($answerCard->canonicalUrl)->toBe('https://example.test/forum/threads/share-card-thread')
        ->and($answerCard->shareUrl)->toBe("https://example.test/forum/threads/share-card-thread#answer-{$answer->id}")
        ->and($answerCard->excerpt)->toBe('Deep linked answer body.')
        ->and($answerCard->author?->name)->toBe('Answer Author')
        ->and($commentCard->isPublic)->toBeTrue()
        ->and($commentCard->canonicalUrl)->toBe('https://example.test/forum/threads/share-card-thread')
        ->and($commentCard->shareUrl)->toBe("https://example.test/forum/threads/share-card-thread#comment-{$comment->id}")
        ->and($commentCard->excerpt)->toBe('Deep linked inline comment.')
        ->and($commentCard->author?->name)->toBe('Comment Author')
        ->and($pendingCard->isPublic)->toBeFalse()
        ->and($pendingCard->title)->toBeNull()
        ->and($pendingCard->excerpt)->toBeNull()
        ->and($pendingCard->imagePayload)->toBeNull()
        ->and($foreignCard->isPublic)->toBeFalse()
        ->and($foreignCard->title)->toBeNull()
        ->and(fn () => $service->forThreadShareCard($thread, answerId: $answer->id, commentId: $comment->id))
        ->toThrow(InvalidArgumentException::class);
});

it('uses fallback image URL under NullOgImageDriver without writing files to disk', function (): void {
    Storage::fake('public');
    config()->set('app.url', 'https://example.test');
    config()->set('seo.og_images.card.fallback_image_url', 'https://cdn.example.test/seo-fallback.png');
    config()->set('forum.seo.fallback_image_url', 'https://cdn.example.test/forum-fallback.png');

    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'null-driver-thread']);
    $service = app(ForumSeoService::class);

    $meta = $service->forThread($thread);

    expect($meta->shareCard?->imageUrl)->toBe('https://cdn.example.test/forum-fallback.png')
        ->and($meta->openGraph?->imageUrl)->toBe('https://cdn.example.test/forum-fallback.png')
        ->and($meta->twitter?->card)->toBe('summary_large_image')
        ->and($meta->twitter?->imageUrl)->toBe('https://cdn.example.test/forum-fallback.png')
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('generates and caches content-hashed PNG share cards once when an active OgImageDriver is bound', function (): void {
    Storage::fake('public');
    config()->set('app.url', 'https://example.test');
    config()->set('seo.og_images.directory', 'seo/og');

    $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true);
    $spyDriver = new class((string) $validPng) implements OgImageDriver
    {
        public int $calls = 0;

        public function __construct(private readonly string $png) {}

        public function renderPng(string $html, int $width = 1200, int $height = 630): string
        {
            $this->calls++;

            return $this->png;
        }
    };

    app()->instance(OgImageDriver::class, $spyDriver);
    app()->forgetInstance(OgImageGenerator::class);

    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'og-cached-thread']);
    $service = app(ForumSeoService::class);

    $first = $service->forThread($thread);
    $second = $service->forThread($thread);

    $files = Storage::disk('public')->allFiles('seo/og');

    expect($spyDriver->calls)->toBe(1)
        ->and($files)->toHaveCount(1)
        ->and($files[0])->toMatch('/\Aseo\/og\/[a-f0-9]{64}\.png\z/')
        ->and($first->shareCard?->imageUrl)->not->toBeNull()
        ->and($first->openGraph?->imageUrl)->toBe($first->shareCard?->imageUrl)
        ->and($first->twitter?->card)->toBe('summary_large_image')
        ->and($first->twitter?->imageUrl)->toBe($first->shareCard?->imageUrl)
        ->and($second->shareCard?->imageUrl)->toBe($first->shareCard?->imageUrl);
});

it('normalizes listing, leaderboard, search, redirect, and auth screen metadata', function (): void {
    config()->set('app.url', 'https://example.test');

    $channel = ForumChannel::factory()->create(['name' => 'General', 'slug' => 'general', 'description' => 'General discussion']);
    $tag = ForumTag::factory()->create(['name' => 'Testing', 'slug' => 'testing']);
    $service = app(ForumSeoService::class);

    $cleanIndex = $service->forIndex(['page' => '1', 'sort' => 'latest', 'status' => '', 'utm_source' => 'x']);
    $pagedIndex = $service->forIndex(['page' => '2']);
    $filteredChannel = $service->forChannel($channel, ['sort' => 'popular', 'page' => '3', 'status' => 'unanswered']);
    $cleanTag = $service->forTag($tag, ['page' => '1']);
    $cleanLeaderboard = $service->forLeaderboard(['period' => 'all_time', 'page' => '1']);
    $weeklyLeaderboard = $service->forLeaderboard(['period' => 'week']);
    $search = $service->forSearch();
    $authBookmarks = $service->forScreen('bookmarks');
    $authEdit = $service->forScreen('thread.edit', ['thread' => 'secret-thread']);

    $redirectUrl = $service->canonicalUrlForRedirect(new ForumSlugRedirectData(
        entity_type: ForumSlugEntityType::Thread,
        entity_id: 10,
        old_slug: 'old-slug',
        current_slug: 'new-slug',
        target_path: '/forum/threads/new-slug',
        status_code: 301,
    ));

    expect($cleanIndex->canonicalUrl)->toBe('https://example.test/forum')
        ->and($cleanIndex->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($cleanIndex->jsonLd)->toHaveCount(1)
        ->and($cleanIndex->jsonLd[0]['@type'])->toBe('WebPage')
        ->and($pagedIndex->canonicalUrl)->toBe('https://example.test/forum?page=2')
        ->and($pagedIndex->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($filteredChannel->canonicalUrl)->toBe('https://example.test/forum/channels/general')
        ->and($filteredChannel->robots)->toBe(RobotsDirective::NoIndexFollow)
        ->and($filteredChannel->jsonLd)->toHaveCount(2)
        ->and($filteredChannel->jsonLd[1]['@type'])->toBe('BreadcrumbList')
        ->and($cleanTag->canonicalUrl)->toBe('https://example.test/forum/tags/testing')
        ->and($cleanTag->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($cleanLeaderboard->canonicalUrl)->toBe('https://example.test/forum/leaderboard')
        ->and($cleanLeaderboard->robots)->toBe(RobotsDirective::IndexFollow)
        ->and($weeklyLeaderboard->canonicalUrl)->toBe('https://example.test/forum/leaderboard')
        ->and($weeklyLeaderboard->robots)->toBe(RobotsDirective::NoIndexFollow)
        ->and($search->canonicalUrl)->toBe('https://example.test/forum/search')
        ->and($search->robots)->toBe(RobotsDirective::NoIndexNoFollow)
        ->and($search->jsonLd)->toBe([])
        ->and($authBookmarks->isPublic)->toBeFalse()
        ->and($authBookmarks->robots)->toBe(RobotsDirective::NoIndexNoFollow)
        ->and($authBookmarks->openGraph)->toBeNull()
        ->and($authBookmarks->jsonLd)->toBe([])
        ->and($authEdit->isPublic)->toBeFalse()
        ->and($authEdit->robots)->toBe(RobotsDirective::NoIndexNoFollow)
        ->and($redirectUrl)->toBe('https://example.test/forum/threads/new-slug');
});

it('fails closed across private guest settings, disabled channels, disabled threads, and non-active posts without OG generation or author leaks', function (): void {
    Storage::fake('public');
    config()->set('app.url', 'https://example.test');
    config()->set('forum.seo.fallback_image_url', 'https://cdn.example.test/should-not-leak.png');

    $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true);
    $spyDriver = new class((string) $validPng) implements OgImageDriver
    {
        public int $calls = 0;

        public function __construct(private readonly string $png) {}

        public function renderPng(string $html, int $width = 1200, int $height = 630): string
        {
            $this->calls++;

            return $this->png;
        }
    };
    $spyAuthors = new class implements ForumAuthorContract
    {
        public int $calls = 0;

        public function resolveAuthor(string $authorId): ForumAuthorData
        {
            $this->calls++;

            return new ForumAuthorData(id: $authorId, name: 'Secret Name');
        }

        public function resolveAuthors(array $authorIds): array
        {
            $this->calls++;

            return [];
        }
    };

    app()->instance(OgImageDriver::class, $spyDriver);
    app()->forgetInstance(OgImageGenerator::class);
    app()->instance(ForumAuthorContract::class, $spyAuthors);

    $service = app(ForumSeoService::class);
    $enabledChannel = ForumChannel::factory()->create(['is_enabled' => true]);
    $disabledChannel = ForumChannel::factory()->create(['is_enabled' => false]);
    $tag = ForumTag::factory()->create();

    $disabledThread = ForumThread::factory()->create(['channel_id' => $enabledChannel->id, 'is_enabled' => false, 'title' => 'Hidden title']);
    $channelHiddenThread = ForumThread::factory()->create(['channel_id' => $disabledChannel->id, 'is_enabled' => true, 'title' => 'Channel hidden']);
    $pendingThread = ForumThread::factory()->create(['channel_id' => $enabledChannel->id, 'title' => 'Pending hidden']);
    $pendingThread->post()->firstOrFail()->update(['status' => ForumPostStatus::PendingModeration]);
    $flaggedThread = ForumThread::factory()->create(['channel_id' => $enabledChannel->id, 'title' => 'Flagged hidden']);
    $flaggedThread->post()->firstOrFail()->update(['status' => ForumPostStatus::Flagged]);
    $spamThread = ForumThread::factory()->create(['channel_id' => $enabledChannel->id, 'title' => 'Spam hidden']);
    $spamThread->post()->firstOrFail()->update(['status' => ForumPostStatus::Spam]);

    $privateCases = [
        $service->forThread($disabledThread),
        $service->forThread($channelHiddenThread),
        $service->forThread($pendingThread),
        $service->forThread($flaggedThread),
        $service->forThread($spamThread),
        $service->forChannel($disabledChannel),
    ];

    foreach ($privateCases as $meta) {
        expect($meta->isPublic)->toBeFalse()
            ->and($meta->robots)->toBe(RobotsDirective::NoIndexNoFollow)
            ->and($meta->title)->toBeNull()
            ->and($meta->description)->toBeNull()
            ->and($meta->openGraph)->toBeNull()
            ->and($meta->twitter)->toBeNull()
            ->and($meta->shareCard)->toBeNull()
            ->and($meta->jsonLd)->toBe([])
            ->and($service->serializeJsonLd($meta))->toBeNull();
    }

    $publicThread = ForumThread::factory()->create(['channel_id' => $enabledChannel->id, 'title' => 'Public until private']);
    config()->set('forum.guest_access.allow_reading', false);

    $guestBlockedMeta = [
        $service->forThread($publicThread),
        $service->forIndex(),
        $service->forChannel($enabledChannel),
        $service->forTag($tag),
        $service->forLeaderboard(),
        $service->forSearch(),
        $service->forScreen('index'),
    ];

    foreach ($guestBlockedMeta as $meta) {
        expect($meta->isPublic)->toBeFalse()
            ->and($meta->robots)->toBe(RobotsDirective::NoIndexNoFollow)
            ->and($meta->title)->toBeNull()
            ->and($meta->description)->toBeNull()
            ->and($meta->openGraph)->toBeNull()
            ->and($meta->twitter)->toBeNull()
            ->and($meta->shareCard)->toBeNull()
            ->and($meta->jsonLd)->toBe([])
            ->and($service->serializeJsonLd($meta))->toBeNull();
    }

    $blockedCard = $service->forThreadShareCard($publicThread);

    expect($blockedCard->isPublic)->toBeFalse()
        ->and($blockedCard->title)->toBeNull()
        ->and($blockedCard->excerpt)->toBeNull()
        ->and($blockedCard->eyebrow)->toBeNull()
        ->and($blockedCard->author)->toBeNull()
        ->and($blockedCard->tags)->toBe([])
        ->and($blockedCard->stats)->toBe([])
        ->and($blockedCard->imageUrl)->toBeNull()
        ->and($blockedCard->imagePayload)->toBeNull()
        ->and($spyDriver->calls)->toBe(0)
        ->and($spyAuthors->calls)->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});
