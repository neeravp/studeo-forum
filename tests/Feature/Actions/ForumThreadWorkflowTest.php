<?php

declare(strict_types=1);

use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;

it('creates a thread with one active root post, tags, and configured reputation', function (): void {
    $channel = ForumChannel::factory()->create();
    $action = app(CreateForumThreadAction::class);

    $thread = $action(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'thread-author',
        'title' => 'How should earned value variance be interpreted?',
        'body' => 'Please explain CV and SV with a practical example.',
        'slug' => 'earned-value-variance',
        'tags' => ['EVM', 'PMP Prep'],
    ]));

    $post = $thread->post()->firstOrFail();

    expect($thread)->toBeInstanceOf(ForumThread::class)
        ->and($thread->channel_id)->toBe($channel->id)
        ->and($thread->slug)->toBe('earned-value-variance')
        ->and($thread->post)->toBeInstanceOf(ForumPost::class)
        ->and($thread->post()->count())->toBe(1)
        ->and($post->author_id)->toBe('thread-author')
        ->and($post->body)->toBe('Please explain CV and SV with a practical example.')
        ->and($post->status)->toBe(ForumPostStatus::Active)
        ->and($thread->tags->pluck('name')->sort()->values()->all())->toBe(['EVM', 'PMP Prep']);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'thread-author',
        'points' => config('forum.reputation.points.thread_created'),
        'action' => 'thread_created',
        'reference_type' => 'thread',
        'reference_id' => $thread->id,
    ]);
});

it('places threads with profanity or excess links into pending moderation without awarding initial reputation', function (): void {
    config()->set('forum.moderation.max_links_per_reply', 1);
    $channel = ForumChannel::factory()->create();
    $action = app(CreateForumThreadAction::class);

    $profaneThread = $action(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'profane-author',
        'title' => 'Clean title',
        'body' => 'Contains banned casino content.',
    ]));

    $linkThread = $action(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'link-author',
        'title' => 'Too many links',
        'body' => 'https://one.test https://two.test',
    ]));

    expect($profaneThread->post()->firstOrFail()->status)->toBe(ForumPostStatus::PendingModeration)
        ->and($profaneThread->post()->firstOrFail()->approved_at)->toBeNull()
        ->and($linkThread->post()->firstOrFail()->status)->toBe(ForumPostStatus::PendingModeration)
        ->and($linkThread->post()->firstOrFail()->approved_at)->toBeNull()
        ->and(ForumReputationLedger::query()->count())->toBe(0);
});

it('preserves original post authorship and supports clearing tags on update', function (): void {
    $channel = ForumChannel::factory()->create();
    $oldTag = ForumTag::factory()->create(['name' => 'Old Tag', 'slug' => 'old-tag']);
    $newTag = ForumTag::factory()->create(['name' => 'New Tag', 'slug' => 'new-tag']);
    $create = app(CreateForumThreadAction::class);
    $thread = $create(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'original-author',
        'title' => 'Original discussion',
        'body' => 'Original root post body.',
        'slug' => 'original-discussion',
        'tags' => [$oldTag->name],
    ]));

    $update = app(UpdateForumThreadAction::class);
    $updated = $update($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'moderator-editor',
        'title' => 'Updated discussion',
        'body' => 'Updated root post body.',
        'tags' => [$newTag->name],
    ]), 'moderator-editor');

    $post = $updated->post()->firstOrFail();

    expect($updated->title)->toBe('Updated discussion')
        ->and($updated->slug)->toBe('original-discussion')
        ->and($post->author_id)->toBe('original-author')
        ->and($post->body)->toBe('Updated root post body.')
        ->and($updated->tags->pluck('name')->all())->toBe(['New Tag'])
        ->and($updated->tags->contains($oldTag))->toBeFalse()
        ->and($updated->tags->contains($newTag))->toBeTrue()
        ->and(ForumReputationLedger::query()->where('action', 'thread_created')->count())->toBe(1);

    $cleared = $update($updated, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'moderator-editor',
        'title' => 'Cleared tags discussion',
        'body' => 'Cleared tags root body.',
        'tags' => [],
    ]), 'moderator-editor');

    expect($cleared->tags)->toBeEmpty()
        ->and($cleared->post()->firstOrFail()->author_id)->toBe('original-author');
});
