<?php

declare(strict_types=1);

use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    Forum::flushState();
    config()->set('forum.routes.enabled', true);
    config()->set('forum.guest_access.allow_reading', true);
    (new ForumServiceProvider(app()))->boot();
});

afterEach(function (): void {
    Forum::flushState();
});

function setApiReader(?string $actorId): void
{
    app()->instance(ForumActorResolver::class, new class($actorId) implements ForumActorResolver
    {
        public function __construct(private readonly ?string $actorId) {}

        public function resolveActorId(): ?string
        {
            return $this->actorId;
        }
    });
}

it('serves all public read endpoints to guests as JSON when allow_reading is true', function (): void {
    $channel = ForumChannel::factory()->create(['name' => 'General', 'slug' => 'general', 'is_enabled' => true]);
    $disabledChannel = ForumChannel::factory()->create(['name' => 'Hidden', 'slug' => 'hidden', 'is_enabled' => false]);
    $tag = ForumTag::factory()->create(['name' => 'Laravel', 'slug' => 'laravel']);

    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'title' => 'How to route JSON', 'slug' => 'how-to-route-json']);
    $thread->tags()->attach($tag->id);
    $thread->post()->firstOrFail()->update(['author_id' => 'author-1', 'body' => 'Question **Markdown** body', 'status' => ForumPostStatus::Active]);

    $related = ForumThread::factory()->create(['channel_id' => $channel->id, 'title' => 'Related routing', 'slug' => 'related-routing']);
    $related->post()->firstOrFail()->update(['author_id' => 'author-2', 'body' => 'Related body', 'status' => ForumPostStatus::Active]);

    $hiddenThread = ForumThread::factory()->create(['channel_id' => $disabledChannel->id, 'slug' => 'hidden-thread']);
    $hiddenThread->post()->firstOrFail()->update(['author_id' => 'author-3', 'status' => ForumPostStatus::Active]);

    ForumReputationLedger::create([
        'user_id' => 'author-1',
        'points' => 20,
        'action' => 'thread_created',
        'reference_type' => 'thread',
        'reference_id' => $thread->id,
    ]);

    setApiReader(null);

    get('/api/forum/channels', ['Accept' => 'text/html'])
        ->assertOk()
        ->assertHeader('content-type', 'application/json')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'general');

    getJson('/api/forum/channels?include_disabled=1')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    getJson('/api/forum/tags')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'laravel');

    getJson('/api/forum/threads')
        ->assertOk()
        ->assertJsonPath('total', 2);

    getJson('/api/forum/threads/popular')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    getJson('/api/forum/threads/trending')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    getJson('/api/forum/threads/search?q=Markdown')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.slug', 'how-to-route-json');

    getJson('/api/forum/threads/how-to-route-json')
        ->assertOk()
        ->assertJsonPath('data.slug', 'how-to-route-json')
        ->assertJsonPath('data.question.viewer_vote', null)
        ->assertJsonPath('data.question.viewer_bookmarked', false);

    getJson('/api/forum/threads/how-to-route-json/related')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'related-routing');

    getJson('/api/forum/leaderboard')
        ->assertOk()
        ->assertJsonPath('data.0.user_id', 'author-1');

    getJson('/api/forum/threads/hidden-thread')->assertNotFound();
    getJson('/api/forum/threads/hidden-thread/related')->assertNotFound();
});

it('blocks guest reads with 401 JSON when allow_reading is false while allowing authenticated actors', function (): void {
    config()->set('forum.guest_access.allow_reading', false);

    $channel = ForumChannel::factory()->create(['slug' => 'general']);
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'private-thread']);
    $thread->post()->firstOrFail()->update(['author_id' => 'author-1', 'status' => ForumPostStatus::Active]);
    ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'author-2', 'status' => ForumPostStatus::Active]);

    setApiReader(null);

    foreach ([
        '/api/forum/channels',
        '/api/forum/tags',
        '/api/forum/threads',
        '/api/forum/threads/popular',
        '/api/forum/threads/trending',
        '/api/forum/threads/search?q=private',
        '/api/forum/threads/private-thread',
        '/api/forum/threads/private-thread/related',
        '/api/forum/leaderboard',
    ] as $uri) {
        get($uri, ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertHeader('content-type', 'application/json');
    }

    setApiReader('viewer-1');

    getJson('/api/forum/threads/private-thread')
        ->assertOk()
        ->assertJsonPath('data.slug', 'private-thread');
});

it('allows include_disabled channels only when actor is authorized', function (): void {
    ForumChannel::factory()->create(['slug' => 'enabled-ch', 'is_enabled' => true]);
    ForumChannel::factory()->create(['slug' => 'disabled-ch', 'is_enabled' => false]);

    setApiReader('user-1');

    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return false;
        }
    });

    getJson('/api/forum/channels?include_disabled=1')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return $context->ability === ForumAbility::ChannelEnable;
        }
    });

    getJson('/api/forum/channels?include_disabled=1')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});
