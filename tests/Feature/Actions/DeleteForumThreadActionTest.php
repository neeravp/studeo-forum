<?php

declare(strict_types=1);

use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;

it('deletes a thread cascade-owned records and appends a reputation reversal', function (): void {
    $channel = ForumChannel::factory()->create();
    $tag = ForumTag::factory()->create(['name' => 'Deletion Coverage', 'slug' => 'deletion-coverage']);
    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'thread-author',
        'title' => 'Thread to delete',
        'body' => 'This thread will be removed.',
        'tags' => [$tag->name],
    ]));
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
    ]);
    $questionComment = ForumComment::factory()->create([
        'post_id' => $post->id,
        'author_id' => 'comment-author',
    ]);
    $answerComment = ForumComment::factory()->forAnswer($answer)->create([
        'post_id' => $post->id,
        'author_id' => 'answer-comment-author',
    ]);

    $deleted = app(DeleteForumThreadAction::class)($thread, 'thread-author');

    expect($deleted)->toBeTrue()
        ->and(ForumThread::find($thread->id))->toBeNull()
        ->and(ForumPost::find($post->id))->toBeNull()
        ->and(ForumAnswer::find($answer->id))->toBeNull()
        ->and(ForumComment::find($questionComment->id))->toBeNull()
        ->and(ForumComment::find($answerComment->id))->toBeNull()
        ->and(ForumTag::find($tag->id))->not->toBeNull();

    forumDatabaseMissing('forum_thread_tag', [
        'thread_id' => $thread->id,
        'tag_id' => $tag->id,
    ]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'thread-author',
        'points' => config('forum.reputation.points.thread_created'),
        'action' => 'thread_created',
        'reference_id' => $thread->id,
    ]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'thread-author',
        'points' => -config('forum.reputation.points.thread_created'),
        'action' => 'thread_deleted',
        'reference_id' => $thread->id,
    ]);

    expect(ForumReputationLedger::query()
        ->where('user_id', 'thread-author')
        ->where('reference_id', $thread->id)
        ->count())->toBe(2);
});
