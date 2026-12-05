<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;

it('relates to its channel and evaluates discussion metadata', function () {
    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'is_pinned' => true,
        'is_locked' => false,
    ]);

    expect($thread->channel->id)->toBe($channel->id)
        ->and($thread->getId())->toBe($thread->id)
        ->and($thread->is_pinned)->toBeTrue()
        ->and($thread->is_locked)->toBeFalse();
});

it('has one root post and keeps authored content out of thread metadata', function () {
    $channel = ForumChannel::factory()->create();
    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => '42',
        'title' => 'A thread with one root post',
        'body' => 'The root post body.',
    ]));

    expect($thread->post)->toBeInstanceOf(ForumPost::class)
        ->and($thread->post()->firstOrFail()->thread_id)->toBe($thread->id)
        ->and($thread->getAttributes())->not->toHaveKeys(['author_id', 'body']);
});

it('enforces one post per thread', function () {
    $channel = ForumChannel::factory()->create();
    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => '42',
        'title' => 'A thread with one root post',
        'body' => 'The root post body.',
    ]));

    expect(fn () => DB::transaction(fn () => ForumPost::factory()->create(['thread_id' => $thread->id])))
        ->toThrow(Exception::class);
});
