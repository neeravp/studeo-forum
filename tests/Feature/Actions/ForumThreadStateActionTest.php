<?php

declare(strict_types=1);

use Studeo\Forum\Actions\LockForumThreadAction;
use Studeo\Forum\Actions\PinForumThreadAction;
use Studeo\Forum\Actions\RecordForumThreadViewAction;
use Studeo\Forum\Models\ForumThread;

it('pins and locks a thread and supports reversing both states', function () {
    $thread = ForumThread::factory()->create([
        'is_pinned' => false,
        'is_locked' => false,
    ]);

    $pinned = app(PinForumThreadAction::class)($thread, 'moderator');
    $locked = app(LockForumThreadAction::class)($thread, 'moderator');

    expect($pinned->is_pinned)->toBeTrue()
        ->and($locked->is_locked)->toBeTrue();

    app(PinForumThreadAction::class)($thread, 'moderator', false);
    app(LockForumThreadAction::class)($thread, 'moderator', false);

    $reloaded = ForumThread::findOrFail($thread->id);

    expect($reloaded->is_pinned)->toBeFalse()
        ->and($reloaded->is_locked)->toBeFalse();

    forumDatabaseHas('forum_threads', [
        'id' => $thread->id,
        'is_pinned' => false,
        'is_locked' => false,
    ]);
});

it('increments thread views from a model or integer identifier', function () {
    $thread = ForumThread::factory()->create(['views_count' => 5]);
    $action = app(RecordForumThreadViewAction::class);

    $action($thread);
    $action($thread->id);

    expect(ForumThread::findOrFail($thread->id)->views_count)->toBe(7);

    forumDatabaseHas('forum_threads', [
        'id' => $thread->id,
        'views_count' => 7,
    ]);
});
