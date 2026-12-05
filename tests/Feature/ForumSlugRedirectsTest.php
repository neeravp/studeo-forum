<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumChannelAction;
use Studeo\Forum\Actions\DeleteForumTagAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Actions\SaveForumTagAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Data\ForumSlugRedirectData;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumSlugRedirect;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\ResolveForumSlugRedirectQuery;
use Studeo\Forum\Support\Tables;

afterEach(function (): void {
    config()->set('forum.screens.prefix', '/forum');
});

it('creates the forum_slug_redirects table respecting Tables helper', function (): void {
    expect(Tables::name('slug_redirects'))->toBe('forum_slug_redirects')
        ->and(Schema::hasTable(Tables::name('slug_redirects')))->toBeTrue();
});

it('records no redirects on entity creation or slug-preserving updates', function (): void {
    $saveChannel = app(SaveForumChannelAction::class);
    $saveTag = app(SaveForumTagAction::class);
    $createThread = app(CreateForumThreadAction::class);
    $updateThread = app(UpdateForumThreadAction::class);

    $channel = $saveChannel(ForumChannelInput::fromValidated([
        'name' => 'Engineering',
        'slug' => 'engineering',
    ]), 'actor-1');

    $tag = $saveTag(ForumTagInput::fromValidated([
        'name' => 'Laravel',
        'slug' => 'laravel',
    ]), 'actor-1');

    $thread = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Initial question',
        'body' => 'Body content',
        'slug' => 'initial-question',
        'tags' => [$tag->name],
    ]));

    $saveChannel(ForumChannelInput::fromValidated([
        'name' => 'Engineering Talk',
        'slug' => 'engineering',
    ]), 'actor-1', $channel);

    $saveTag(ForumTagInput::fromValidated([
        'name' => 'Laravel PHP',
        'slug' => 'laravel',
    ]), 'actor-1', $tag);

    $updateThread($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Initial question edited',
        'body' => 'Updated body content',
        'slug' => 'initial-question',
        'tags' => [$tag->name],
    ]), 'actor-1');

    expect(ForumSlugRedirect::query()->count())->toBe(0);
});

it('records slug changes for channels, tags, and threads and resolves 301 targets with screen prefix', function (): void {
    config()->set('forum.screens.prefix', '/community');

    $saveChannel = app(SaveForumChannelAction::class);
    $saveTag = app(SaveForumTagAction::class);
    $createThread = app(CreateForumThreadAction::class);
    $updateThread = app(UpdateForumThreadAction::class);
    $resolve = app(ResolveForumSlugRedirectQuery::class);

    $channel = $saveChannel(ForumChannelInput::fromValidated(['name' => 'General', 'slug' => 'general']), 'actor-1');
    $saveChannel(ForumChannelInput::fromValidated(['name' => 'General', 'slug' => 'general-chat']), 'actor-1', $channel);

    $tag = $saveTag(ForumTagInput::fromValidated(['name' => 'PHP', 'slug' => 'php']), 'actor-1');
    $saveTag(ForumTagInput::fromValidated(['name' => 'PHP', 'slug' => 'php-lang']), 'actor-1', $tag);

    $thread = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Old slug thread',
        'body' => 'Body',
        'slug' => 'old-thread-slug',
    ]));
    $updateThread($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'New slug thread',
        'body' => 'Body',
        'slug' => 'new-thread-slug',
    ]), 'actor-1');

    $channelRedirect = $resolve(ForumSlugEntityType::Channel, 'general');
    $tagRedirect = $resolve('tag', 'php');
    $threadRedirect = $resolve(ForumSlugEntityType::Thread, 'old-thread-slug');

    expect($channelRedirect)->toBeInstanceOf(ForumSlugRedirectData::class)
        ->and($channelRedirect?->status_code)->toBe(301)
        ->and($channelRedirect?->current_slug)->toBe('general-chat')
        ->and($channelRedirect?->target_path)->toBe('/community/channels/general-chat')
        ->and($tagRedirect?->status_code)->toBe(301)
        ->and($tagRedirect?->current_slug)->toBe('php-lang')
        ->and($tagRedirect?->target_path)->toBe('/community/tags/php-lang')
        ->and($threadRedirect?->status_code)->toBe(301)
        ->and($threadRedirect?->current_slug)->toBe('new-thread-slug')
        ->and($threadRedirect?->target_path)->toBe('/community/threads/new-thread-slug');
});

it('resolves chained renames in one hop and avoids self-redirect loops on rename-back', function (): void {
    $channel = ForumChannel::factory()->create(['slug' => 'help']);
    $createThread = app(CreateForumThreadAction::class);
    $updateThread = app(UpdateForumThreadAction::class);
    $saveChannel = app(SaveForumChannelAction::class);
    $resolve = app(ResolveForumSlugRedirectQuery::class);

    $thread = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Chain thread',
        'body' => 'Body',
        'slug' => 'slug-a',
    ]));

    $thread = $updateThread($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Chain thread',
        'body' => 'Body',
        'slug' => 'slug-b',
    ]), 'actor-1');

    $thread = $updateThread($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Chain thread',
        'body' => 'Body',
        'slug' => 'slug-c',
    ]), 'actor-1');

    expect($resolve(ForumSlugEntityType::Thread, 'slug-a')?->current_slug)->toBe('slug-c')
        ->and($resolve(ForumSlugEntityType::Thread, 'slug-a')?->target_path)->toBe('/forum/threads/slug-c')
        ->and($resolve(ForumSlugEntityType::Thread, 'slug-b')?->current_slug)->toBe('slug-c');

    $saveChannel(ForumChannelInput::fromValidated(['name' => 'Alpha', 'slug' => 'ch-b']), 'actor-1', $channel);
    $saveChannel(ForumChannelInput::fromValidated(['name' => 'Alpha', 'slug' => 'ch-a']), 'actor-1', $channel->fresh());

    expect($resolve(ForumSlugEntityType::Channel, 'ch-a'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Channel, 'ch-b')?->current_slug)->toBe('ch-a');

    $thread = $updateThread($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Chain thread',
        'body' => 'Body',
        'slug' => 'slug-a',
    ]), 'actor-1');

    expect($resolve(ForumSlugEntityType::Thread, 'slug-a'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Thread, 'slug-c')?->current_slug)->toBe('slug-a');
});

it('clears stale redirect rows when creating a new entity with a previously redirected slug', function (): void {
    $channel = ForumChannel::factory()->create();
    $createThread = app(CreateForumThreadAction::class);
    $updateThread = app(UpdateForumThreadAction::class);
    $resolve = app(ResolveForumSlugRedirectQuery::class);

    $first = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'First',
        'body' => 'Body',
        'slug' => 'reused-slug',
    ]));
    $updateThread($first, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'First',
        'body' => 'Body',
        'slug' => 'first-renamed',
    ]), 'actor-1');

    expect($resolve(ForumSlugEntityType::Thread, 'reused-slug')?->entity_id)->toBe($first->id);

    $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-2',
        'title' => 'Second',
        'body' => 'Body',
        'slug' => 'reused-slug',
    ]));

    expect($resolve(ForumSlugEntityType::Thread, 'reused-slug'))->toBeNull();
    forumDatabaseMissing('forum_slug_redirects', [
        'entity_type' => 'thread',
        'old_slug' => 'reused-slug',
    ]);
});

it('removes slug redirect rows when deleting channels, tags, or threads', function (): void {
    $saveChannel = app(SaveForumChannelAction::class);
    $saveTag = app(SaveForumTagAction::class);
    $createThread = app(CreateForumThreadAction::class);
    $updateThread = app(UpdateForumThreadAction::class);

    $channel = $saveChannel(ForumChannelInput::fromValidated(['name' => 'Ch One', 'slug' => 'ch-one']), 'actor-1');
    $saveChannel(ForumChannelInput::fromValidated(['name' => 'Ch One', 'slug' => 'ch-two']), 'actor-1', $channel);

    $tag = $saveTag(ForumTagInput::fromValidated(['name' => 'Tag One', 'slug' => 'tag-one']), 'actor-1');
    $saveTag(ForumTagInput::fromValidated(['name' => 'Tag One', 'slug' => 'tag-two']), 'actor-1', $tag);

    $threadInChannel = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Cascade thread',
        'body' => 'Body',
        'slug' => 'cascade-old',
    ]));
    $updateThread($threadInChannel, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Cascade thread',
        'body' => 'Body',
        'slug' => 'cascade-new',
    ]), 'actor-1');

    $otherChannel = ForumChannel::factory()->create();
    $standaloneThread = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $otherChannel->id,
        'author_id' => 'actor-1',
        'title' => 'Standalone thread',
        'body' => 'Body',
        'slug' => 'standalone-old',
    ]));
    $updateThread($standaloneThread, ForumThreadInput::fromValidated([
        'channel_id' => $otherChannel->id,
        'author_id' => 'actor-1',
        'title' => 'Standalone thread',
        'body' => 'Body',
        'slug' => 'standalone-new',
    ]), 'actor-1');

    app(DeleteForumThreadAction::class)($standaloneThread, 'actor-1');
    forumDatabaseMissing('forum_slug_redirects', ['entity_type' => 'thread', 'entity_id' => $standaloneThread->id]);

    app(DeleteForumTagAction::class)($tag, 'actor-1');
    forumDatabaseMissing('forum_slug_redirects', ['entity_type' => 'tag', 'entity_id' => $tag->id]);

    $channel->refresh();
    app(DeleteForumChannelAction::class)($channel, 'actor-1');
    forumDatabaseMissing('forum_slug_redirects', ['entity_type' => 'channel', 'entity_id' => $channel->id]);
    forumDatabaseMissing('forum_slug_redirects', ['entity_type' => 'thread', 'entity_id' => $threadInChannel->id]);
});

it('fails closed on hidden or non-public targets while supporting non-public lookup mode and defensive guards', function (): void {
    $resolve = app(ResolveForumSlugRedirectQuery::class);
    $channel = ForumChannel::factory()->create(['slug' => 'public-ch', 'is_enabled' => true]);
    $disabledChannel = ForumChannel::factory()->create(['slug' => 'hidden-ch-new', 'is_enabled' => false]);

    ForumSlugRedirect::factory()->create([
        'entity_type' => ForumSlugEntityType::Channel->value,
        'entity_id' => $disabledChannel->id,
        'old_slug' => 'hidden-ch-old',
    ]);

    $disabledThread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'slug' => 'disabled-th-new',
        'is_enabled' => false,
    ]);
    ForumSlugRedirect::factory()->create([
        'entity_type' => ForumSlugEntityType::Thread->value,
        'entity_id' => $disabledThread->id,
        'old_slug' => 'disabled-th-old',
    ]);

    $threadInDisabledChannel = ForumThread::factory()->create([
        'channel_id' => $disabledChannel->id,
        'slug' => 'ch-disabled-th-new',
        'is_enabled' => true,
    ]);
    ForumSlugRedirect::factory()->create([
        'entity_type' => ForumSlugEntityType::Thread->value,
        'entity_id' => $threadInDisabledChannel->id,
        'old_slug' => 'ch-disabled-th-old',
    ]);

    $pendingThread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'pending-th-new']);
    $pendingThread->post()->firstOrFail()->update(['status' => ForumPostStatus::PendingModeration]);
    ForumSlugRedirect::factory()->create([
        'entity_type' => ForumSlugEntityType::Thread->value,
        'entity_id' => $pendingThread->id,
        'old_slug' => 'pending-th-old',
    ]);

    $flaggedThread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'flagged-th-new']);
    $flaggedThread->post()->firstOrFail()->update(['status' => ForumPostStatus::Flagged]);
    ForumSlugRedirect::factory()->create([
        'entity_type' => ForumSlugEntityType::Thread->value,
        'entity_id' => $flaggedThread->id,
        'old_slug' => 'flagged-th-old',
    ]);

    $spamThread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'spam-th-new']);
    $spamThread->post()->firstOrFail()->update(['status' => ForumPostStatus::Spam]);
    ForumSlugRedirect::factory()->create([
        'entity_type' => ForumSlugEntityType::Thread->value,
        'entity_id' => $spamThread->id,
        'old_slug' => 'spam-th-old',
    ]);

    ForumSlugRedirect::factory()->create([
        'entity_type' => ForumSlugEntityType::Thread->value,
        'entity_id' => $disabledThread->id,
        'old_slug' => 'disabled-th-new',
    ]);

    expect($resolve(ForumSlugEntityType::Channel, 'hidden-ch-old'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Channel, 'hidden-ch-old', onlyPublic: false)?->current_slug)->toBe('hidden-ch-new')
        ->and($resolve(ForumSlugEntityType::Thread, 'disabled-th-old'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Thread, 'disabled-th-old', onlyPublic: false)?->current_slug)->toBe('disabled-th-new')
        ->and($resolve(ForumSlugEntityType::Thread, 'ch-disabled-th-old'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Thread, 'pending-th-old'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Thread, 'flagged-th-old'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Thread, 'spam-th-old'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Thread, 'disabled-th-new', onlyPublic: false))->toBeNull()
        ->and($resolve('unknown', 'disabled-th-old'))->toBeNull()
        ->and($resolve(ForumSlugEntityType::Thread, '   '))->toBeNull();
});

it('rolls back slug redirects atomically when UpdateForumThreadAction fails', function (): void {
    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'before-failure']);
    $thread->post()->delete();

    expect(fn () => app(UpdateForumThreadAction::class)($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Should rollback',
        'body' => 'Body',
        'slug' => 'after-failure',
    ]), 'actor-1'))->toThrow(ForumContentNotFoundException::class);

    expect($thread->fresh()?->slug)->toBe('before-failure')
        ->and(DB::table(Tables::name('slug_redirects'))->count())->toBe(0);
});

it('generates clean lowercase fallback slugs for symbol-only, emoji-only, and normal thread titles', function (): void {
    $channel = ForumChannel::factory()->create();
    $createThread = app(CreateForumThreadAction::class);

    $symbols = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => '!!!',
        'body' => 'Symbols only title',
    ]));

    $emoji = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => '🔥🚀',
        'body' => 'Emoji only title',
    ]));

    $normal = $createThread(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'Earned Value Guide',
        'body' => 'Normal title',
    ]));

    expect($symbols->slug)->toMatch('/\Athread-[a-z0-9]{6}\z/')
        ->and($emoji->slug)->toMatch('/\Athread-[a-z0-9]{6}\z/')
        ->and($normal->slug)->toMatch('/\Aearned-value-guide-[a-z0-9]{6}\z/')
        ->and(str_starts_with($symbols->slug, '-'))->toBeFalse()
        ->and(str_starts_with($emoji->slug, '-'))->toBeFalse();
});
