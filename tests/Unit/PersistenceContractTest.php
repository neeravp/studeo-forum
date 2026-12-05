<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Models\ForumUserSuspension;

it('hydrates documented casts and enum values', function (): void {
    $channel = ForumChannel::factory()->create(['order' => '4']);
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'is_pinned' => 1,
        'is_locked' => 0,
    ]);
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id, 'answer_id' => $answer->id]);
    $reaction = ForumReaction::factory()->create([
        'reactable_type' => 'answer',
        'reactable_id' => $answer->id,
        'type' => ForumReactionType::Like,
    ]);
    $flag = ForumFlag::factory()->create([
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ]);
    $ledger = ForumReputationLedger::factory()->create(['points' => '12', 'actor_id' => 'actor-1']);
    $suspension = ForumUserSuspension::factory()->create([
        'suspended_until' => '2030-01-01 00:00:00',
    ]);

    expect($channel->order)->toBe(4)
        ->and($channel->is_pinned)->toBeFalse()
        ->and($channel->is_enabled)->toBeTrue()
        ->and($thread->is_pinned)->toBeTrue()
        ->and($thread->is_locked)->toBeFalse()
        ->and($thread->is_enabled)->toBeTrue()
        ->and($thread->answers_count)->toBe(0)
        ->and($post->status)->toBe(ForumPostStatus::Active)
        ->and($post->bookmarks_count)->toBe(0)
        ->and($answer->status)->toBe(ForumPostStatus::Active)
        ->and($answer->bookmarks_count)->toBe(0)
        ->and($comment->status)->toBe(ForumPostStatus::Active)
        ->and($comment->bookmarks_count)->toBe(0)
        ->and($comment->answer_id)->toBe($answer->id)
        ->and($reaction->type)->toBe(ForumReactionType::Like)
        ->and($reaction->scope)->toBe('vote')
        ->and($flag->reason)->toBe(ForumFlagReason::Spam)
        ->and($ledger->points)->toBe(12)
        ->and($ledger->actor_id)->toBe('actor-1')
        ->and($suspension->suspended_until)->toBeInstanceOf(DateTimeInterface::class);
});

it('keeps counters and route slugs consistent', function (): void {
    $channel = ForumChannel::factory()->create([
        'name' => 'Architecture Review',
        'slug' => 'architecture-review',
    ]);
    $tag = ForumTag::factory()->create([
        'name' => 'Persistence',
        'slug' => 'persistence',
    ]);
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'views_count' => 3,
    ]);
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id]);
    $thread->tags()->attach($tag);

    $post->increment('likes_count');
    $post->increment('bookmarks_count');
    $post->increment('comments_count');
    $answer->increment('comments_count');
    $answer->increment('bookmarks_count');
    $comment->increment('bookmarks_count');
    $thread->increment('answers_count');

    expect($channel->getRouteKeyName())->toBe('slug')
        ->and($tag->getRouteKeyName())->toBe('slug')
        ->and($thread->getRouteKeyName())->toBe('slug')
        ->and(ForumPost::findOrFail($post->id)->likes_count)->toBe(1)
        ->and(ForumPost::findOrFail($post->id)->bookmarks_count)->toBe(1)
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->bookmarks_count)->toBe(1)
        ->and(ForumComment::findOrFail($comment->id)->bookmarks_count)->toBe(1)
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1)
        ->and(ForumThread::findOrFail($thread->id)->views_count)->toBe(3)
        ->and($thread->tags()->whereKey($tag->id)->exists())->toBeTrue();
});

it('does not require a host identity table for external references', function (): void {
    $post = ForumPost::factory()->create([
        'author_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    ]);

    expect($post->author_id)->toBe('01ARZ3NDEKTSV4RRFFQ69G5FAV')
        ->and(collect(Schema::getForeignKeys('forum_posts'))->pluck('columns')->flatten()->all())
        ->not->toContain('author_id')
        ->and(collect(Schema::getForeignKeys('forum_answers'))->pluck('columns')->flatten()->all())
        ->not->toContain('author_id')
        ->and(collect(Schema::getForeignKeys('forum_comments'))->pluck('columns')->flatten()->all())
        ->not->toContain('author_id');
});
