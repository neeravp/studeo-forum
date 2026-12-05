<?php

declare(strict_types=1);

use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Models\ForumUserSuspension;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\json;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function (): void {
    Forum::flushState();
    config()->set('forum.routes.enabled', true);
    (new ForumServiceProvider(app()))->boot();
});

afterEach(function (): void {
    Forum::flushState();
});

function actingAsForumActor(?string $actorId): void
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

it('forbids guests with 401 JSON on all mutating and actor-scoped routes even when allow_voting and allow_posting are true', function (): void {
    config()->set('forum.guest_access.allow_reading', true);
    config()->set('forum.guest_access.allow_voting', true);
    config()->set('forum.guest_access.allow_posting', true);

    $channel = ForumChannel::factory()->create(['slug' => 'general']);
    $tag = ForumTag::factory()->create(['slug' => 'php']);
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'guest-lock-thread']);
    $post = $thread->post()->firstOrFail();
    $post->update(['author_id' => 'author-1', 'status' => ForumPostStatus::Active]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'author-2', 'status' => ForumPostStatus::Active]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id, 'author_id' => 'author-3', 'status' => ForumPostStatus::Active]);

    actingAsForumActor(null);

    $requests = [
        ['GET', '/api/forum/me/bookmarks', []],
        ['GET', '/api/forum/me/reputation', []],
        ['GET', '/api/forum/moderation/queue', []],
        ['POST', '/api/forum/channels', ['name' => 'New']],
        ['PUT', "/api/forum/channels/{$channel->slug}", ['name' => 'Updated']],
        ['DELETE', "/api/forum/channels/{$channel->slug}", []],
        ['PATCH', "/api/forum/channels/{$channel->slug}/pin", ['pinned' => true]],
        ['PATCH', "/api/forum/channels/{$channel->slug}/enabled", ['enabled' => false]],
        ['POST', '/api/forum/tags', ['name' => 'New Tag']],
        ['PUT', "/api/forum/tags/{$tag->slug}", ['name' => 'Updated Tag']],
        ['DELETE', "/api/forum/tags/{$tag->slug}", []],
        ['POST', '/api/forum/threads', ['channel_id' => $channel->id, 'title' => 'T', 'body' => 'B']],
        ['PUT', "/api/forum/threads/{$thread->slug}", ['channel_id' => $channel->id, 'title' => 'T', 'body' => 'B']],
        ['DELETE', "/api/forum/threads/{$thread->slug}", []],
        ['PATCH', "/api/forum/threads/{$thread->slug}/pin", ['pinned' => true]],
        ['PATCH', "/api/forum/threads/{$thread->slug}/lock", ['locked' => true]],
        ['PATCH', "/api/forum/threads/{$thread->slug}/enabled", ['enabled' => false]],
        ['PATCH', "/api/forum/threads/{$thread->slug}/best-answer/{$answer->id}", []],
        ['DELETE', "/api/forum/threads/{$thread->slug}/best-answer", []],
        ['POST', "/api/forum/threads/{$thread->slug}/answers", ['body' => 'Answer']],
        ['PUT', "/api/forum/answers/{$answer->id}", ['body' => 'Updated']],
        ['DELETE', "/api/forum/answers/{$answer->id}", []],
        ['POST', '/api/forum/comments', ['post_id' => $post->id, 'body' => 'Comment']],
        ['PUT', "/api/forum/comments/{$comment->id}", ['body' => 'Updated']],
        ['DELETE', "/api/forum/comments/{$comment->id}", []],
        ['POST', '/api/forum/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'like']],
        ['POST', '/api/forum/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam']],
        ['PATCH', "/api/forum/moderation/post/{$post->id}", ['status' => 'active']],
        ['GET', '/api/forum/suspensions', []],
        ['POST', '/api/forum/suspensions', ['user_id' => 'author-1', 'reason' => 'abuse']],
        ['DELETE', '/api/forum/suspensions/author-1', []],
        ['POST', '/api/forum/images', []],
    ];

    foreach ($requests as [$method, $uri, $payload]) {
        json($method, $uri, $payload)
            ->assertUnauthorized();
    }

    // Invalid payloads must still fail with 401 middleware denial rather than 422 validation errors.
    postJson('/api/forum/threads', [])->assertUnauthorized();
});

it('prevents actor and status spoofing, denies unauthorized actors with 403, and maps validation and ForumException statuses', function (): void {
    $channel = ForumChannel::factory()->create(['slug' => 'general']);
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'main-thread']);
    $post = $thread->post()->firstOrFail();
    $post->update(['author_id' => 'actor-1', 'status' => ForumPostStatus::Active]);
    $otherThread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'other-thread']);
    $otherThread->post()->firstOrFail()->update(['author_id' => 'actor-2', 'status' => ForumPostStatus::Active]);
    $otherAnswer = ForumAnswer::factory()->create(['thread_id' => $otherThread->id, 'author_id' => 'actor-2', 'status' => ForumPostStatus::Active]);

    actingAsForumActor('actor-1');

    // Spoofed author_id / status ignored.
    $threadResponse = postJson('/api/forum/threads', [
        'channel_id' => $channel->id,
        'author_id' => 'spoofed-actor',
        'title' => 'Created via API',
        'body' => 'Thread **body**',
    ])->assertCreated();

    expect($threadResponse->json('data.author_id'))->toBe('actor-1');

    $commentResponse = postJson('/api/forum/comments', [
        'post_id' => $post->id,
        'author_id' => 'spoofed-actor',
        'status' => 'spam',
        'body' => 'Clean comment',
    ])->assertCreated();

    expect($commentResponse->json('data.author_id'))->toBe('actor-1')
        ->and($commentResponse->json('data.status'))->toBe('active');

    // Validation 422
    postJson('/api/forum/threads', ['channel_id' => $channel->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'body']);

    // ForumException HTTP status mappings: 422, 404, 409, 403
    postJson('/api/forum/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'like'])
        ->assertUnprocessable(); // SelfReactionNotAllowedException

    postJson('/api/forum/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'bookmark'])
        ->assertOk()
        ->assertJsonPath('data.action', 'added');

    postJson('/api/forum/reactions', ['reactable_type' => 'post', 'reactable_id' => 999999, 'type' => 'like'])
        ->assertNotFound(); // ForumContentNotFoundException

    patchJson("/api/forum/threads/{$thread->slug}/best-answer/{$otherAnswer->id}")
        ->assertUnprocessable(); // InvalidBestAnswerException

    postJson('/api/forum/comments', ['post_id' => $post->id, 'answer_id' => $otherAnswer->id, 'body' => 'Mismatch'])
        ->assertUnprocessable(); // InvalidCommentTargetException

    patchJson('/api/forum/moderation/thread/1', ['status' => 'active'])
        ->assertUnprocessable(); // UnsupportedTargetTypeException

    postJson('/api/forum/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam'])
        ->assertCreated();
    postJson('/api/forum/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam'])
        ->assertStatus(409); // DuplicateFlagException

    $thread->update(['is_locked' => true]);
    postJson("/api/forum/threads/{$thread->slug}/answers", ['body' => 'Locked answer'])
        ->assertUnprocessable(); // ThreadLockedException

    ForumUserSuspension::create(['user_id' => 'actor-1', 'reason' => 'Spam', 'suspended_until' => now()->addDay()]);
    postJson('/api/forum/threads', ['channel_id' => $channel->id, 'title' => 'Blocked', 'body' => 'Body'])
        ->assertForbidden(); // UserSuspendedException

    // Host ForumAuthorizer denial -> 403
    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return false;
        }
    });

    getJson('/api/forum/moderation/queue')->assertForbidden();
    postJson('/api/forum/channels', ['name' => 'Denied'])->assertForbidden();
});

it('executes full CRUD, moderation, suspension, and actor-scoped discovery endpoints when authorized', function (): void {
    actingAsForumActor('mod-1');

    $channelSlug = postJson('/api/forum/channels', ['name' => 'Support', 'order' => 1])
        ->assertCreated()
        ->json('data.slug');

    putJson("/api/forum/channels/{$channelSlug}", ['name' => 'Support Updated', 'slug' => $channelSlug])
        ->assertOk()
        ->assertJsonPath('data.name', 'Support Updated');

    patchJson("/api/forum/channels/{$channelSlug}/pin", ['pinned' => true])
        ->assertOk()
        ->assertJsonPath('data.is_pinned', true);

    patchJson("/api/forum/channels/{$channelSlug}/enabled", ['enabled' => false])
        ->assertOk()
        ->assertJsonPath('data.is_enabled', false);

    patchJson("/api/forum/channels/{$channelSlug}/enabled", ['enabled' => true])
        ->assertOk();

    $tagSlug = postJson('/api/forum/tags', ['name' => 'API'])
        ->assertCreated()
        ->json('data.slug');

    putJson("/api/forum/tags/{$tagSlug}", ['name' => 'API v2', 'slug' => $tagSlug])
        ->assertOk()
        ->assertJsonPath('data.name', 'API v2');

    $channelId = ForumChannel::query()->where('slug', $channelSlug)->value('id');
    $threadSlug = postJson('/api/forum/threads', [
        'channel_id' => $channelId,
        'title' => 'First API thread',
        'body' => 'Question content',
        'tags' => ['API v2'],
    ])->assertCreated()->json('data.slug');

    putJson("/api/forum/threads/{$threadSlug}", [
        'channel_id' => $channelId,
        'title' => 'Updated API thread',
        'slug' => $threadSlug,
        'body' => 'Updated question content',
        'tags' => [],
    ])->assertOk()->assertJsonPath('data.title', 'Updated API thread');

    patchJson("/api/forum/threads/{$threadSlug}/pin", ['pinned' => true])->assertOk()->assertJsonPath('data.is_pinned', true);
    patchJson("/api/forum/threads/{$threadSlug}/lock", ['locked' => true])->assertOk()->assertJsonPath('data.is_locked', true);
    patchJson("/api/forum/threads/{$threadSlug}/lock", ['locked' => false])->assertOk()->assertJsonPath('data.is_locked', false);
    patchJson("/api/forum/threads/{$threadSlug}/enabled", ['enabled' => false])->assertOk()->assertJsonPath('data.is_enabled', false);
    patchJson("/api/forum/threads/{$threadSlug}/enabled", ['enabled' => true])->assertOk();

    actingAsForumActor('answer-author');
    $answerId = postJson("/api/forum/threads/{$threadSlug}/answers", ['body' => 'Detailed answer'])
        ->assertCreated()
        ->json('data.id');

    putJson("/api/forum/answers/{$answerId}", ['body' => 'Edited answer'])
        ->assertOk()
        ->assertJsonPath('data.body', 'Edited answer');

    $commentId = postJson('/api/forum/comments', ['answer_id' => $answerId, 'body' => 'Answer comment'])
        ->assertCreated()
        ->json('data.id');

    putJson("/api/forum/comments/{$commentId}", ['body' => 'Edited comment'])
        ->assertOk()
        ->assertJsonPath('data.body', 'Edited comment');

    actingAsForumActor('mod-1');
    patchJson("/api/forum/threads/{$threadSlug}/best-answer/{$answerId}")
        ->assertOk()
        ->assertJsonPath('data.best_answer_id', $answerId);

    deleteJson("/api/forum/threads/{$threadSlug}/best-answer")
        ->assertOk()
        ->assertJsonPath('data.best_answer_id', null);

    postJson('/api/forum/reactions', ['reactable_type' => 'answer', 'reactable_id' => $answerId, 'type' => 'bookmark'])
        ->assertOk();

    getJson('/api/forum/me/bookmarks')
        ->assertOk()
        ->assertJsonPath('total', 1);

    getJson('/api/forum/me/reputation')
        ->assertOk()
        ->assertJsonStructure(['data', 'total', 'current_page']);

    postJson('/api/forum/flags', ['flaggable_type' => 'comment', 'flaggable_id' => $commentId, 'reason' => 'off_topic'])
        ->assertCreated();

    getJson('/api/forum/moderation/queue')
        ->assertOk()
        ->assertJsonPath('total', 1);

    patchJson("/api/forum/moderation/comment/{$commentId}", ['status' => 'spam'])
        ->assertOk()
        ->assertJsonPath('data.status', 'spam');

    postJson('/api/forum/suspensions', ['user_id' => 'target-user', 'reason' => 'Spamming'])
        ->assertCreated()
        ->assertJsonPath('data.user_id', 'target-user');

    deleteJson('/api/forum/suspensions/target-user')
        ->assertOk()
        ->assertJsonPath('data.unsuspended', true);

    deleteJson("/api/forum/comments/{$commentId}")->assertNoContent();
    deleteJson("/api/forum/answers/{$answerId}")->assertNoContent();
    deleteJson("/api/forum/threads/{$threadSlug}")->assertNoContent();
    deleteJson("/api/forum/tags/{$tagSlug}")->assertNoContent();
    deleteJson("/api/forum/channels/{$channelSlug}")->assertNoContent();
});
