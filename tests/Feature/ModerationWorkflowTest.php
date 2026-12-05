<?php

declare(strict_types=1);

use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\ModerateForumContentAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumUserSuspension;

it('quarantines posts, answers and comments at the configured unresolved flag threshold', function (): void {
    config()->set('forum.moderation.flag_threshold_for_quarantine', 2);

    $post = ForumPost::factory()->create(['status' => ForumPostStatus::Active]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $post->thread_id, 'status' => ForumPostStatus::Active]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id, 'status' => ForumPostStatus::Active]);
    $action = app(FlagForumContentAction::class);

    foreach (['post' => $post->id, 'answer' => $answer->id, 'comment' => $comment->id] as $type => $id) {
        $action(ForumFlagInput::fromValidated([
            'user_id' => "{$type}-reporter-1",
            'flaggable_type' => $type,
            'flaggable_id' => $id,
            'reason' => ForumFlagReason::Spam,
            'notes' => 'First report',
        ]));
        $action(ForumFlagInput::fromValidated([
            'user_id' => "{$type}-reporter-2",
            'flaggable_type' => $type,
            'flaggable_id' => $id,
            'reason' => ForumFlagReason::Inappropriate,
        ]));
    }

    expect(ForumPost::findOrFail($post->id)->status)->toBe(ForumPostStatus::Flagged)
        ->and(ForumAnswer::findOrFail($answer->id)->status)->toBe(ForumPostStatus::Flagged)
        ->and(ForumComment::findOrFail($comment->id)->status)->toBe(ForumPostStatus::Flagged)
        ->and(ForumFlag::query()->where('flaggable_type', 'post')->where('flaggable_id', $post->id)->count())->toBe(2)
        ->and(ForumFlag::query()->where('flaggable_type', 'answer')->where('flaggable_id', $answer->id)->count())->toBe(2)
        ->and(ForumFlag::query()->where('flaggable_type', 'comment')->where('flaggable_id', $comment->id)->count())->toBe(2)
        ->and(ForumFlag::query()->where('notes', 'First report')->exists())->toBeTrue();
});

it('rejects duplicate unresolved flags by the same user, missing targets and unsupported flaggable types', function (): void {
    $post = ForumPost::factory()->create(['status' => ForumPostStatus::Active]);
    $action = app(FlagForumContentAction::class);

    $firstFlag = $action(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ]));

    expect(fn () => $action(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Inappropriate,
    ])))->toThrow(DomainException::class, 'already flagged');

    $firstFlag->update(['resolved_at' => now()]);

    $reFlag = $action(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ]));

    expect($reFlag)->toBeInstanceOf(ForumFlag::class);

    expect(fn () => $action(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => 999999,
        'reason' => ForumFlagReason::Spam,
    ])))->toThrow(DomainException::class, 'not found');

    expect(fn () => $action(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'thread',
        'flaggable_id' => $post->thread_id,
        'reason' => ForumFlagReason::Spam,
    ])))->toThrow(DomainException::class, 'Unsupported flaggable type');
});

it('counts only unresolved flags toward quarantine', function (): void {
    config()->set('forum.moderation.flag_threshold_for_quarantine', 2);

    $post = ForumPost::factory()->create(['status' => ForumPostStatus::Active]);
    $flagAction = app(FlagForumContentAction::class);

    $resolvedFlag = ForumFlag::factory()->create([
        'user_id' => 'resolved-reporter',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'resolved_at' => now(),
    ]);
    $flagAction(ForumFlagInput::fromValidated([
        'user_id' => 'active-reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ]));

    expect($resolvedFlag->isResolved())->toBeTrue()
        ->and(ForumPost::findOrFail($post->id)->status)->toBe(ForumPostStatus::Active);

    $flagAction(ForumFlagInput::fromValidated([
        'user_id' => 'active-reporter-2',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Harassment,
    ]));

    expect(ForumPost::findOrFail($post->id)->status)->toBe(ForumPostStatus::Flagged);
});

it('resolves flags and rewards thread_created only on first approval of a pending root post', function (): void {
    $neverApproved = ForumPost::factory()->pending()->create(['author_id' => 'pending-author']);
    $flag = ForumFlag::factory()->create([
        'flaggable_type' => 'post',
        'flaggable_id' => $neverApproved->id,
        'resolved_at' => null,
    ]);
    $action = app(ModerateForumContentAction::class);

    $approved = $action($neverApproved, ForumPostStatus::Active, 'moderator');

    expect($approved->status)->toBe(ForumPostStatus::Active)
        ->and($approved->approved_at)->not->toBeNull()
        ->and(ForumFlag::findOrFail($flag->id)->isResolved())->toBeTrue();

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'pending-author',
        'points' => config('forum.reputation.points.thread_created'),
        'action' => 'thread_created',
        'reference_type' => 'thread',
        'reference_id' => $neverApproved->thread_id,
    ]);

    $previouslyApproved = ForumPost::factory()->create([
        'author_id' => 'restored-author',
        'status' => ForumPostStatus::Flagged,
        'approved_at' => now()->subDay(),
    ]);

    $restored = $action($previouslyApproved, ForumPostStatus::Active, 'moderator');

    expect($restored->status)->toBe(ForumPostStatus::Active)
        ->and(ForumReputationLedger::query()->where('user_id', 'restored-author')->count())->toBe(0);
});

it('resolves flags when a post is moderated to spam without approving it', function (): void {
    $post = ForumPost::factory()->pending()->create();
    $flag = ForumFlag::factory()->create([
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'resolved_at' => null,
    ]);

    $moderated = app(ModerateForumContentAction::class)($post, ForumPostStatus::Spam, 'moderator');

    expect($moderated->status)->toBe(ForumPostStatus::Spam)
        ->and($moderated->approved_at)->toBeNull()
        ->and(ForumFlag::findOrFail($flag->id)->isResolved())->toBeTrue();
});

it('enforces active suspensions and permits comments after temporary expiry', function (): void {
    $post = ForumPost::factory()->create();
    $suspend = app(SuspendForumUserAction::class);
    $suspension = $suspend('suspended-user', 'Repeated spam', 'moderator', now()->addDay());

    expect($suspension->isCurrentlySuspended())->toBeTrue();
    expect(fn () => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'suspended-user',
        'body' => 'Not allowed yet',
    ])))->toThrow(DomainException::class, 'currently suspended');

    $suspension->update(['suspended_until' => now()->subSecond()]);

    $comment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'suspended-user',
        'body' => 'Allowed after expiry',
    ]));

    expect($comment->author_id)->toBe('suspended-user')
        ->and(ForumUserSuspension::query()->where('user_id', 'suspended-user')->active()->exists())->toBeFalse();
});

it('keeps permanent suspensions active', function (): void {
    $suspension = app(SuspendForumUserAction::class)('permanently-suspended', 'Severe abuse', 'moderator');

    expect($suspension->suspended_until)->toBeNull()
        ->and($suspension->isCurrentlySuspended())->toBeTrue()
        ->and(ForumUserSuspension::query()->where('user_id', 'permanently-suspended')->active()->exists())->toBeTrue();
});
