<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Event;
use Studeo\Forum\Actions\AwardForumReputationPointsAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumAnswerAction;
use Studeo\Forum\Actions\DeleteForumChannelAction;
use Studeo\Forum\Actions\DeleteForumCommentAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Actions\SaveForumTagAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Events\ForumContentFlagged;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Exceptions\UserSuspendedException;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetPendingModerationQueueQuery;
use Studeo\Forum\Queries\GetThreadBySlugQuery;
use Studeo\Forum\Queries\SearchForumThreadsQuery;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

afterEach(function (): void {
    Forum::flushState();
});

function setSecurityActor(?string $actorId): void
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

function bootForumApiForSecurityTests(): void
{
    Forum::flushState();
    config()->set('forum.routes.enabled', true);
    (new ForumServiceProvider(app()))->boot();
}

/**
 * @param  list<ForumAbility>  $allowedAbilities
 */
function allowOnlyForumAbilities(array $allowedAbilities): void
{
    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class($allowedAbilities) implements ForumAuthorizer
    {
        /**
         * @param  list<ForumAbility>  $allowedAbilities
         */
        public function __construct(private readonly array $allowedAbilities) {}

        public function allows(ForumAuthorizationContext $context): bool
        {
            return in_array($context->ability, $this->allowedAbilities, true);
        }
    });
}

it('blocks pin/lock privilege escalation via HTTP and enforces pin/lock abilities on CreateForumThreadAction', function (): void {
    bootForumApiForSecurityTests();
    $channel = ForumChannel::factory()->create();

    allowOnlyForumAbilities([ForumAbility::ThreadCreate, ForumAbility::ThreadUpdate]);
    setSecurityActor('regular-user');

    $created = postJson('/api/forum/threads', [
        'channel_id' => $channel->id,
        'title' => 'Escalation attempt',
        'body' => 'Trying to pin and lock via HTTP.',
        'is_pinned' => true,
        'is_locked' => true,
    ])->assertCreated();

    $threadSlug = (string) $created->json('data.slug');
    $thread = ForumThread::query()->where('slug', $threadSlug)->firstOrFail();

    expect($created->json('data.is_pinned'))->toBeFalse()
        ->and($created->json('data.is_locked'))->toBeFalse()
        ->and($thread->is_pinned)->toBeFalse()
        ->and($thread->is_locked)->toBeFalse();

    $thread->update(['is_pinned' => true]);

    $updated = putJson("/api/forum/threads/{$thread->slug}", [
        'channel_id' => $channel->id,
        'title' => 'Edited preserving pin',
        'slug' => $thread->slug,
        'body' => 'Trying to lock via HTTP edit.',
        'is_pinned' => false,
        'is_locked' => true,
    ])->assertOk();

    $thread->refresh();
    expect($updated->json('data.is_pinned'))->toBeTrue()
        ->and($updated->json('data.is_locked'))->toBeFalse()
        ->and($thread->is_pinned)->toBeTrue()
        ->and($thread->is_locked)->toBeFalse();

    expect(fn () => app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'regular-user',
        'title' => 'Direct pin denied',
        'body' => 'Body',
        'is_pinned' => true,
    ])))->toThrow(AuthorizationException::class);

    expect(fn () => app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'regular-user',
        'title' => 'Direct lock denied',
        'body' => 'Body',
        'is_locked' => true,
    ])))->toThrow(AuthorizationException::class);

    allowOnlyForumAbilities([ForumAbility::ThreadCreate, ForumAbility::ThreadPin, ForumAbility::ThreadLock]);
    $privileged = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'mod-user',
        'title' => 'Direct pin and lock allowed',
        'body' => 'Body',
        'is_pinned' => true,
        'is_locked' => true,
    ]));

    expect($privileged->is_pinned)->toBeTrue()
        ->and($privileged->is_locked)->toBeTrue();
});

it('hardens thread creation and updates against missing channels, locked threads, suspensions, pin overwrite, and profanity', function (): void {
    $channel = ForumChannel::factory()->create();
    $create = app(CreateForumThreadAction::class);
    $update = app(UpdateForumThreadAction::class);

    expect(fn () => $create(ForumThreadInput::fromValidated([
        'channel_id' => 999999,
        'author_id' => 'author-1',
        'title' => 'Missing channel thread',
        'body' => 'Body',
    ])))->toThrow(ForumContentNotFoundException::class, 'channel');

    $thread = $create(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Pinned clean thread',
        'body' => 'Initial clean body.',
        'is_pinned' => true,
    ]));

    expect(fn () => $update($thread, ForumThreadInput::fromValidated([
        'channel_id' => 999999,
        'author_id' => 'author-1',
        'title' => 'Moved to missing channel',
        'body' => 'Body',
    ]), 'author-1'))->toThrow(ForumContentNotFoundException::class, 'channel');

    $preservedPin = $update($thread->refresh(), ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Updated title without pin flag',
        'body' => 'Clean updated body.',
    ]), 'author-1');

    expect($preservedPin->is_pinned)->toBeTrue()
        ->and($preservedPin->post?->status)->toBe(ForumPostStatus::Active);

    $quarantined = $update($preservedPin->refresh(), ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Clean title',
        'body' => 'Now contains casino spam.',
    ]), 'author-1');

    expect($quarantined->post?->status)->toBe(ForumPostStatus::PendingModeration);

    $stillPending = $update($quarantined->refresh(), ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Cleaned title',
        'body' => 'Cleaned body waiting for moderator approval.',
    ]), 'author-1');

    expect($stillPending->post?->status)->toBe(ForumPostStatus::PendingModeration);

    $linkFiltered = $create(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-2',
        'title' => 'Link heavy update check',
        'body' => 'Initial clean body.',
    ]));
    config()->set('forum.moderation.max_links_per_reply', 1);
    $linkFiltered = $update($linkFiltered->refresh(), ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-2',
        'title' => 'Two links',
        'body' => 'https://one.test https://two.test',
    ]), 'author-2');
    expect($linkFiltered->post?->status)->toBe(ForumPostStatus::PendingModeration);

    app(SuspendForumUserAction::class)('suspended-editor', 'Abuse', 'mod-1');
    expect(fn () => $update($preservedPin->refresh(), ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'suspended-editor',
        'title' => 'Blocked edit',
        'body' => 'Blocked edit body.',
    ]), 'suspended-editor'))->toThrow(UserSuspendedException::class);

    $preservedPin->update(['is_locked' => true]);
    expect(fn () => $update($preservedPin->refresh(), ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Locked edit',
        'body' => 'Should fail on locked thread.',
    ]), 'author-1'))->toThrow(ThreadLockedException::class);
});

it('scopes the moderation queue strictly to the actor granted moderation abilities', function (): void {
    bootForumApiForSecurityTests();

    $thread = ForumThread::factory()->create();
    $activePost = $thread->post()->firstOrFail();
    $pendingPost = ForumPost::factory()->pending()->create(['body' => 'Pending post item']);
    $pendingAnswer = ForumAnswer::factory()->pending()->create(['thread_id' => $thread->id, 'body' => 'Pending answer item']);
    $pendingComment = ForumComment::factory()->pending()->create(['post_id' => $activePost->id, 'body' => 'Pending comment item']);

    setSecurityActor('comment-mod');
    allowOnlyForumAbilities([ForumAbility::CommentModerate]);

    $commentOnly = getJson('/api/forum/moderation/queue')->assertOk();
    expect($commentOnly->json('total'))->toBe(1)
        ->and($commentOnly->json('data.0.content_type'))->toBe('comment')
        ->and($commentOnly->json('data.0.content_id'))->toBe($pendingComment->id);

    getJson('/api/forum/moderation/queue?type=post')->assertForbidden();
    getJson('/api/forum/moderation/queue?type=answer')->assertForbidden();
    getJson('/api/forum/moderation/queue?type=comment')->assertOk()->assertJsonPath('total', 1);

    setSecurityActor('post-answer-mod');
    allowOnlyForumAbilities([ForumAbility::PostModerate, ForumAbility::AnswerModerate]);

    $postsAndAnswers = getJson('/api/forum/moderation/queue')->assertOk();
    $returnedTypes = array_column($postsAndAnswers->json('data'), 'content_type');
    sort($returnedTypes);

    expect($postsAndAnswers->json('total'))->toBe(2)
        ->and($returnedTypes)->toBe(['answer', 'post'])
        ->and($postsAndAnswers->json('data.0.content_id'))->toBeIn([$pendingPost->id, $pendingAnswer->id]);

    $queueQuery = app(GetPendingModerationQueueQuery::class);
    $emptyResult = $queueQuery(type: []);
    $invalidResult = $queueQuery(type: ['unknown']);

    expect($emptyResult)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($emptyResult->total())->toBe(0)
        ->and($invalidResult->total())->toBe(0);
});

it('blocks suspended users from reacting, bookmarking, and flagging content', function (): void {
    bootForumApiForSecurityTests();

    $post = ForumPost::factory()->create(['author_id' => 'content-author', 'likes_count' => 0, 'bookmarks_count' => 0]);
    app(SuspendForumUserAction::class)('suspended-actor', 'Abuse', 'mod-1');

    expect(fn () => app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'suspended-actor',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ])))->toThrow(UserSuspendedException::class);

    expect(fn () => app(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'suspended-actor',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Bookmark,
    ])))->toThrow(UserSuspendedException::class);

    expect(fn () => app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'suspended-actor',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ])))->toThrow(UserSuspendedException::class);

    setSecurityActor('suspended-actor');
    postJson('/api/forum/reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => 'like'])->assertForbidden();
    postJson('/api/forum/flags', ['flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => 'spam'])->assertForbidden();

    $post->refresh();
    expect($post->likes_count)->toBe(0)
        ->and($post->bookmarks_count)->toBe(0)
        ->and(ForumReaction::query()->count())->toBe(0)
        ->and(ForumFlag::query()->count())->toBe(0)
        ->and(ForumReputationLedger::query()->count())->toBe(0);
});

it('reverses exact capped thread_created points, skips unapproved threads, and deduplicates one-shot reversals', function (): void {
    $channel = ForumChannel::factory()->create();
    $createThread = app(CreateForumThreadAction::class);
    $deleteThread = app(DeleteForumThreadAction::class);
    $award = app(AwardForumReputationPointsAction::class);

    $pendingThread = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'pending-thread-author',
        'title' => 'Pending thread',
        'body' => 'Contains viagra spam.',
    ]));

    $deleteThread($pendingThread, 'mod-1');

    expect(ForumReputationLedger::query()->user('pending-thread-author')->count())->toBe(0);

    config(['forum.reputation.daily_cap' => 25]);
    $award(ForumReputationPointInput::fromValidated([
        'user_id' => 'capped-thread-author',
        'points' => 20,
        'action' => 'seed_bonus',
    ]));

    $cappedThread = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'capped-thread-author',
        'title' => 'Partially capped thread',
        'body' => 'Clean thread body.',
    ]));

    expect((int) ForumReputationLedger::query()->user('capped-thread-author')->sum('points'))->toBe(25);

    $deleteThread($cappedThread, 'mod-1');

    expect((int) ForumReputationLedger::query()->user('capped-thread-author')->sum('points'))->toBe(20);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'capped-thread-author',
        'points' => -5,
        'action' => 'thread_deleted',
        'reference_type' => 'thread',
        'reference_id' => $cappedThread->id,
    ]);

    $firstOneShot = $award(ForumReputationPointInput::fromValidated([
        'user_id' => 'oneshot-user',
        'points' => -15,
        'action' => 'answer_deleted',
        'reference_type' => 'answer',
        'reference_id' => 987,
        'is_reversal' => true,
    ]));
    $duplicateOneShot = $award(ForumReputationPointInput::fromValidated([
        'user_id' => 'oneshot-user',
        'points' => -15,
        'action' => 'answer_deleted',
        'reference_type' => 'answer',
        'reference_id' => 987,
        'is_reversal' => true,
    ]));

    expect($firstOneShot)->not->toBeNull()
        ->and($duplicateOneShot)->toBeNull()
        ->and(ForumReputationLedger::query()->user('oneshot-user')->count())->toBe(1);
});

it('does not downgrade Spam or PendingModeration targets on flag threshold and prevents unsigned counter underflow', function (): void {
    config()->set('forum.moderation.flag_threshold_for_quarantine', 1);

    $spamPost = ForumPost::factory()->create(['status' => ForumPostStatus::Spam]);
    $pendingAnswer = ForumAnswer::factory()->pending()->create(['thread_id' => $spamPost->thread_id]);
    $zeroComment = ForumComment::factory()->create([
        'post_id' => $spamPost->id,
        'likes_count' => 0,
        'dislikes_count' => 0,
        'bookmarks_count' => 0,
    ]);

    Event::fake([ForumContentFlagged::class]);

    $flagAction = app(FlagForumContentAction::class);
    $flagAction(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $spamPost->id,
        'reason' => ForumFlagReason::Spam,
    ]));
    $flagAction(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-2',
        'flaggable_type' => 'answer',
        'flaggable_id' => $pendingAnswer->id,
        'reason' => ForumFlagReason::Inappropriate,
    ]));

    expect($spamPost->fresh()?->status)->toBe(ForumPostStatus::Spam)
        ->and($pendingAnswer->fresh()?->status)->toBe(ForumPostStatus::PendingModeration);

    Event::assertDispatched(ForumContentFlagged::class, 2);
    Event::assertDispatched(ForumContentFlagged::class, static fn (ForumContentFlagged $e): bool => $e->quarantined === false);

    $zeroPost = ForumPost::factory()->create(['likes_count' => 0, 'dislikes_count' => 0, 'bookmarks_count' => 0]);
    $zeroAnswer = ForumAnswer::factory()->create(['thread_id' => $zeroPost->thread_id, 'likes_count' => 0, 'dislikes_count' => 0, 'bookmarks_count' => 0]);

    foreach ([$zeroPost, $zeroAnswer, $zeroComment] as $reactable) {
        $reactable->decrementLikes();
        $reactable->decrementDislikes();
        $reactable->decrementBookmarks();
        $reactable->refresh();

        expect($reactable->likes_count)->toBe(0)
            ->and($reactable->dislikes_count)->toBe(0)
            ->and($reactable->bookmarks_count)->toBe(0);
    }
});

it('purges polymorphic reactions and flags across deleted comments, answers, threads, and channels', function (): void {
    $react = app(ToggleForumReactionAction::class);
    $flag = app(FlagForumContentAction::class);

    $standalonePost = ForumPost::factory()->create(['author_id' => 'author-1']);
    $comment = ForumComment::factory()->create(['post_id' => $standalonePost->id, 'author_id' => 'author-2']);
    $react(ForumReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'comment', 'reactable_id' => $comment->id, 'type' => ForumReactionType::Like]));
    $flag(ForumFlagInput::fromValidated(['user_id' => 'flagger-1', 'flaggable_type' => 'comment', 'flaggable_id' => $comment->id, 'reason' => ForumFlagReason::Spam]));

    app(DeleteForumCommentAction::class)($comment, 'mod-1');

    forumDatabaseMissing('forum_reactions', ['reactable_type' => 'comment', 'reactable_id' => $comment->id]);
    forumDatabaseMissing('forum_flags', ['flaggable_type' => 'comment', 'flaggable_id' => $comment->id]);

    $answer = ForumAnswer::factory()->create(['thread_id' => $standalonePost->thread_id, 'author_id' => 'author-2']);
    $answerComment = ForumComment::factory()->forAnswer($answer)->create(['post_id' => $standalonePost->id, 'author_id' => 'author-3']);
    $react(ForumReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'answer', 'reactable_id' => $answer->id, 'type' => ForumReactionType::Like]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'comment', 'reactable_id' => $answerComment->id, 'type' => ForumReactionType::Bookmark]));
    $flag(ForumFlagInput::fromValidated(['user_id' => 'flagger-1', 'flaggable_type' => 'answer', 'flaggable_id' => $answer->id, 'reason' => ForumFlagReason::Spam]));
    $flag(ForumFlagInput::fromValidated(['user_id' => 'flagger-1', 'flaggable_type' => 'comment', 'flaggable_id' => $answerComment->id, 'reason' => ForumFlagReason::Spam]));

    app(DeleteForumAnswerAction::class)($answer, 'mod-1');

    forumDatabaseMissing('forum_reactions', ['reactable_type' => 'answer', 'reactable_id' => $answer->id]);
    forumDatabaseMissing('forum_flags', ['flaggable_type' => 'answer', 'flaggable_id' => $answer->id]);
    forumDatabaseMissing('forum_reactions', ['reactable_type' => 'comment', 'reactable_id' => $answerComment->id]);
    forumDatabaseMissing('forum_flags', ['flaggable_type' => 'comment', 'flaggable_id' => $answerComment->id]);

    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();
    $post->update(['author_id' => 'author-1']);
    $tAnswer = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => 'author-2']);
    $tComment = ForumComment::factory()->create(['post_id' => $post->id, 'author_id' => 'author-3']);
    $react(ForumReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => ForumReactionType::Like]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'answer', 'reactable_id' => $tAnswer->id, 'type' => ForumReactionType::Like]));
    $flag(ForumFlagInput::fromValidated(['user_id' => 'flagger-1', 'flaggable_type' => 'comment', 'flaggable_id' => $tComment->id, 'reason' => ForumFlagReason::Spam]));

    app(DeleteForumThreadAction::class)($thread, 'mod-1');

    forumDatabaseMissing('forum_reactions', ['reactable_type' => 'post', 'reactable_id' => $post->id]);
    forumDatabaseMissing('forum_reactions', ['reactable_type' => 'answer', 'reactable_id' => $tAnswer->id]);
    forumDatabaseMissing('forum_flags', ['flaggable_type' => 'comment', 'flaggable_id' => $tComment->id]);

    $channel = ForumChannel::factory()->create();
    $cThread = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $cPost = $cThread->post()->firstOrFail();
    $cPost->update(['author_id' => 'author-1']);
    $cAnswer = ForumAnswer::factory()->create(['thread_id' => $cThread->id, 'author_id' => 'author-2']);
    $cComment = ForumComment::factory()->create(['post_id' => $cPost->id, 'author_id' => 'author-3']);
    $react(ForumReactionInput::fromValidated(['user_id' => 'voter-1', 'reactable_type' => 'post', 'reactable_id' => $cPost->id, 'type' => ForumReactionType::Bookmark]));
    $flag(ForumFlagInput::fromValidated(['user_id' => 'flagger-1', 'flaggable_type' => 'answer', 'flaggable_id' => $cAnswer->id, 'reason' => ForumFlagReason::OffTopic]));
    $flag(ForumFlagInput::fromValidated(['user_id' => 'flagger-2', 'flaggable_type' => 'comment', 'flaggable_id' => $cComment->id, 'reason' => ForumFlagReason::Spam]));

    app(DeleteForumChannelAction::class)($channel, 'mod-1');

    expect(ForumReaction::query()->count())->toBe(0)
        ->and(ForumFlag::query()->count())->toBe(0);
});

it('normalizes hostile slugs across actions and safely handles blank or symbol-only tags', function (): void {
    $saveChannel = app(SaveForumChannelAction::class);
    $saveTag = app(SaveForumTagAction::class);
    $createThread = app(CreateForumThreadAction::class);
    $updateThread = app(UpdateForumThreadAction::class);

    $channel = $saveChannel(ForumChannelInput::fromValidated([
        'name' => 'Channel',
        'slug' => '../../admin/panel',
    ]), 'mod-1');

    $tag = $saveTag(ForumTagInput::fromValidated([
        'name' => 'Tag',
        'slug' => 'https://evil.test/foo',
    ]), 'mod-1');

    $thread = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Safe slug thread',
        'body' => 'Body',
        'slug' => '!!!',
    ]));
    $createdSlug = $thread->slug;

    $updated = $updateThread($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'author-1',
        'title' => 'Updated',
        'body' => 'Body',
        'slug' => '../evil/path',
    ]), 'author-1');

    expect($channel->slug)->toBe('adminpanel')
        ->and($tag->slug)->toBe('httpseviltestfoo')
        ->and($createdSlug)->toMatch('/\Athread-[a-z0-9]{6}\z/')
        ->and($updated->slug)->toBe('evilpath')
        ->and(ForumTag::resolve('   '))->toBeNull();

    $emojiTagOne = ForumTag::resolve('🔥🔥🔥');
    $emojiTagTwo = ForumTag::resolve('🚀✨');

    expect($emojiTagOne)->not->toBeNull()
        ->and($emojiTagOne?->slug)->toMatch('/\Atag-[a-z0-9]{6}\z/')
        ->and($emojiTagTwo)->not->toBeNull()
        ->and($emojiTagTwo?->slug)->toMatch('/\Atag-[a-z0-9]{6}\z/')
        ->and($emojiTagTwo?->id)->not->toBe($emojiTagOne?->id);
});

it('escapes SQL LIKE wildcards and ignores blank search terms in SearchForumThreadsQuery', function (): void {
    $channel = ForumChannel::factory()->create();
    $percentThread = ForumThread::factory()->create(['channel_id' => $channel->id, 'title' => 'Achieving 100% test coverage']);
    $underscoreThread = ForumThread::factory()->create(['channel_id' => $channel->id, 'title' => 'Naming snake_case variables']);
    ForumThread::factory()->create(['channel_id' => $channel->id, 'title' => 'Plain unrelated topic']);

    $search = app(SearchForumThreadsQuery::class);

    expect($search('')->total())->toBe(0)
        ->and($search('   ')->total())->toBe(0)
        ->and($search('%')->total())->toBe(1)
        ->and($search('%')->pluck('id')->all())->toBe([$percentThread->id])
        ->and($search('100%')->pluck('id')->all())->toBe([$percentThread->id])
        ->and($search('_')->total())->toBe(1)
        ->and($search('_')->pluck('id')->all())->toBe([$underscoreThread->id])
        ->and($search('snake_case')->pluck('id')->all())->toBe([$underscoreThread->id]);
});

it('renders sanitized body_html on HTTP write responses and masks non-active best_answer_id on detail reads', function (): void {
    bootForumApiForSecurityTests();
    setSecurityActor('writer-1');

    $channel = ForumChannel::factory()->create();

    $threadResponse = postJson('/api/forum/threads', [
        'channel_id' => $channel->id,
        'title' => 'Markdown API response',
        'body' => '**Bold** <script>alert(1)</script>',
    ])->assertCreated();

    $threadSlug = (string) $threadResponse->json('data.slug');
    $thread = ForumThread::query()->where('slug', $threadSlug)->firstOrFail();
    $post = $thread->post()->firstOrFail();

    expect($threadResponse->json('data.body_html'))->toContain('<strong>Bold</strong>', '&lt;script&gt;')
        ->and($threadResponse->json('data.body_html'))->not->toContain('<script>');

    $updatedThreadResponse = putJson("/api/forum/threads/{$threadSlug}", [
        'channel_id' => $channel->id,
        'title' => 'Updated Markdown API response',
        'slug' => $threadSlug,
        'body' => 'Updated *question*',
    ])->assertOk();

    expect($updatedThreadResponse->json('data.body_html'))->toContain('<em>question</em>');

    $answerResponse = postJson("/api/forum/threads/{$threadSlug}/answers", [
        'body' => '**Answer** <script>bad</script>',
    ])->assertCreated();
    $answerId = (int) $answerResponse->json('data.id');

    expect($answerResponse->json('data.body_html'))->toContain('<strong>Answer</strong>', '&lt;script&gt;')
        ->and($answerResponse->json('data.body_html'))->not->toContain('<script>');

    $updatedAnswerResponse = putJson("/api/forum/answers/{$answerId}", [
        'body' => 'Edited **answer**',
    ])->assertOk();

    expect($updatedAnswerResponse->json('data.body_html'))->toContain('<strong>answer</strong>');

    $commentResponse = postJson('/api/forum/comments', [
        'post_id' => $post->id,
        'body' => '**Inline** comment <script>bad</script>',
    ])->assertCreated();
    $commentId = (int) $commentResponse->json('data.id');

    expect($commentResponse->json('data.body_html'))->toContain('<strong>Inline</strong>', '&lt;script&gt;')
        ->and($commentResponse->json('data.body_html'))->not->toContain('<p>', '<script>');

    $updatedCommentResponse = putJson("/api/forum/comments/{$commentId}", [
        'body' => 'Edited *inline* comment',
    ])->assertOk();

    expect($updatedCommentResponse->json('data.body_html'))->toContain('<em>inline</em>')
        ->and($updatedCommentResponse->json('data.body_html'))->not->toContain('<p>');

    $flaggedAnswer = ForumAnswer::factory()->flagged()->create(['thread_id' => $thread->id]);
    $thread->update(['best_answer_id' => $flaggedAnswer->id]);

    $detail = app(GetThreadBySlugQuery::class)($threadSlug);

    expect($detail)->not->toBeNull()
        ->and($detail?->best_answer_id)->toBeNull()
        ->and($detail?->answers)->toHaveCount(1);
});
