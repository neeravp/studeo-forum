<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Studeo\Forum\Actions\DeleteForumChannelAction;
use Studeo\Forum\Actions\DeleteForumTagAction;
use Studeo\Forum\Actions\PinForumChannelAction;
use Studeo\Forum\Actions\ToggleForumChannelEnabledAction;
use Studeo\Forum\Actions\ToggleForumThreadEnabledAction;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Events\ForumChannelDeleted;
use Studeo\Forum\Events\ForumChannelEnabledToggled;
use Studeo\Forum\Events\ForumChannelPinned;
use Studeo\Forum\Events\ForumTagDeleted;
use Studeo\Forum\Events\ForumThreadEnabledToggled;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Tests\Support\RecordingDenyAuthorizer;

it('pins and unpins a forum channel with idempotency and ChannelPin authorization', function (): void {
    $channel = ForumChannel::factory()->create(['is_pinned' => false]);

    Event::fake([ForumChannelPinned::class]);

    $pinned = app(PinForumChannelAction::class)($channel, 'admin-1', true);
    expect($pinned->is_pinned)->toBeTrue();
    forumDatabaseHas('forum_channels', ['id' => $channel->id, 'is_pinned' => true]);
    Event::assertDispatched(ForumChannelPinned::class, static fn (ForumChannelPinned $e): bool => $e->channelId === $channel->id
        && $e->actorId === 'admin-1'
        && $e->isPinned === true);

    Event::fake([ForumChannelPinned::class]);
    app(PinForumChannelAction::class)($pinned, 'admin-1', true);
    Event::assertNotDispatched(ForumChannelPinned::class);

    $unpinned = app(PinForumChannelAction::class)($pinned, 'admin-2', false);
    expect($unpinned->is_pinned)->toBeFalse();
    Event::assertDispatched(ForumChannelPinned::class, static fn (ForumChannelPinned $e): bool => $e->channelId === $channel->id
        && $e->actorId === 'admin-2'
        && $e->isPinned === false);
});

it('toggles channel and thread enabled flags idempotently with canonical abilities', function (): void {
    $channel = ForumChannel::factory()->create(['is_enabled' => true]);
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'is_enabled' => true]);

    Event::fake([ForumChannelEnabledToggled::class, ForumThreadEnabledToggled::class]);

    $disabledChannel = app(ToggleForumChannelEnabledAction::class)($channel, 'mod-1', false);
    expect($disabledChannel->is_enabled)->toBeFalse();
    forumDatabaseHas('forum_channels', ['id' => $channel->id, 'is_enabled' => false]);
    Event::assertDispatched(ForumChannelEnabledToggled::class, static fn (ForumChannelEnabledToggled $e): bool => $e->channelId === $channel->id
        && $e->actorId === 'mod-1'
        && $e->isEnabled === false);

    $disabledThread = app(ToggleForumThreadEnabledAction::class)($thread, 'mod-2', false);
    expect($disabledThread->is_enabled)->toBeFalse();
    forumDatabaseHas('forum_threads', ['id' => $thread->id, 'is_enabled' => false]);
    Event::assertDispatched(ForumThreadEnabledToggled::class, static fn (ForumThreadEnabledToggled $e): bool => $e->threadId === $thread->id
        && $e->actorId === 'mod-2'
        && $e->isEnabled === false);

    Event::fake([ForumChannelEnabledToggled::class, ForumThreadEnabledToggled::class]);
    app(ToggleForumChannelEnabledAction::class)($disabledChannel, 'mod-1', false);
    app(ToggleForumThreadEnabledAction::class)($disabledThread, 'mod-2', false);
    Event::assertNotDispatched(ForumChannelEnabledToggled::class);
    Event::assertNotDispatched(ForumThreadEnabledToggled::class);

    app(ToggleForumChannelEnabledAction::class)($disabledChannel, 'mod-1', true);
    app(ToggleForumThreadEnabledAction::class)($disabledThread, 'mod-2', true);
    expect($channel->fresh()?->is_enabled)->toBeTrue()
        ->and($thread->fresh()?->is_enabled)->toBeTrue();
});

it('deletes a forum channel cascading owned discussions and emits ForumChannelDeleted', function (): void {
    $channel = ForumChannel::factory()->create(['slug' => 'retired-channel']);
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id]);
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);
    $comment = ForumComment::factory()->forAnswer($answer)->create(['post_id' => $post->id]);

    Event::fake([ForumChannelDeleted::class]);

    $deleted = app(DeleteForumChannelAction::class)($channel, 'admin-1');

    expect($deleted)->toBeTrue()
        ->and(ForumChannel::find($channel->id))->toBeNull()
        ->and(ForumThread::find($thread->id))->toBeNull()
        ->and(ForumPost::find($post->id))->toBeNull()
        ->and(ForumAnswer::find($answer->id))->toBeNull()
        ->and(ForumComment::find($comment->id))->toBeNull();

    Event::assertDispatched(ForumChannelDeleted::class, static fn (ForumChannelDeleted $e): bool => $e->channelId === $channel->id
        && $e->slug === 'retired-channel'
        && $e->actorId === 'admin-1');
});

it('deletes a forum tag detaching pivot rows without deleting threads', function (): void {
    $tag = ForumTag::factory()->create(['name' => 'Legacy', 'slug' => 'legacy']);
    $thread = ForumThread::factory()->create();
    $thread->tags()->attach($tag);

    Event::fake([ForumTagDeleted::class]);

    $deleted = app(DeleteForumTagAction::class)($tag, 'admin-2');

    expect($deleted)->toBeTrue()
        ->and(ForumTag::find($tag->id))->toBeNull()
        ->and(ForumThread::find($thread->id))->not->toBeNull();

    forumDatabaseMissing('forum_thread_tag', ['tag_id' => $tag->id]);

    Event::assertDispatched(ForumTagDeleted::class, static fn (ForumTagDeleted $e): bool => $e->tagId === $tag->id
        && $e->slug === 'legacy'
        && $e->actorId === 'admin-2');
});

it('fails closed when channel or tag state/delete actions are denied', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $channel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id]);

    expect(fn () => app(PinForumChannelAction::class)($channel, 'actor'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ToggleForumChannelEnabledAction::class)($channel, 'actor', false))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ToggleForumThreadEnabledAction::class)($thread, 'actor', false))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteForumChannelAction::class)($channel, 'actor'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteForumTagAction::class)($tag, 'actor'))
        ->toThrow(AuthorizationException::class);

    expect(array_map(static fn ($c): ForumAbility => $c->ability, $authorizer->contexts))->toBe([
        ForumAbility::ChannelPin,
        ForumAbility::ChannelEnable,
        ForumAbility::ThreadEnable,
        ForumAbility::ChannelDelete,
        ForumAbility::TagDelete,
    ]);
});
