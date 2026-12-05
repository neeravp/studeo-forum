<?php

declare(strict_types=1);

use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\SelfReactionNotAllowedException;
use Studeo\Forum\Exceptions\UnsupportedTargetTypeException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;

it('adds reactions to posts, answers and comments with matching counters', function (): void {
    $post = ForumPost::factory()->create([
        'author_id' => 'post-author',
        'likes_count' => 0,
        'dislikes_count' => 0,
    ]);
    $answer = ForumAnswer::factory()->create([
        'thread_id' => $post->thread_id,
        'author_id' => 'answer-author',
        'likes_count' => 0,
        'dislikes_count' => 0,
    ]);
    $comment = ForumComment::factory()->create([
        'post_id' => $post->id,
        'author_id' => 'comment-author',
        'likes_count' => 0,
        'dislikes_count' => 0,
    ]);
    $action = app(ToggleForumReactionAction::class);

    $action(ForumReactionInput::fromValidated([
        'user_id' => 'post-voter',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));
    $action(ForumReactionInput::fromValidated([
        'user_id' => 'answer-voter',
        'reactable_type' => 'answer',
        'reactable_id' => $answer->id,
        'type' => ForumReactionType::Like,
    ]));
    $action(ForumReactionInput::fromValidated([
        'user_id' => 'comment-voter',
        'reactable_type' => 'comment',
        'reactable_id' => $comment->id,
        'type' => ForumReactionType::Dislike,
    ]));

    expect(ForumPost::findOrFail($post->id)->likes_count)->toBe(1)
        ->and(ForumPost::findOrFail($post->id)->dislikes_count)->toBe(0)
        ->and(ForumAnswer::findOrFail($answer->id)->likes_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->dislikes_count)->toBe(0)
        ->and(ForumComment::findOrFail($comment->id)->likes_count)->toBe(0)
        ->and(ForumComment::findOrFail($comment->id)->dislikes_count)->toBe(1);

    expect(ForumReaction::query()->where('user_id', 'post-voter')->count())->toBe(1)
        ->and(ForumReaction::query()->where('user_id', 'answer-voter')->count())->toBe(1)
        ->and(ForumReaction::query()->where('user_id', 'comment-voter')->count())->toBe(1);
});

it('removes a reaction when the same type is toggled twice', function (): void {
    $post = ForumPost::factory()->create([
        'author_id' => 'author',
        'likes_count' => 0,
        'dislikes_count' => 0,
    ]);
    $action = app(ToggleForumReactionAction::class);
    $data = ForumReactionInput::fromValidated([
        'user_id' => 'voter',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]);

    expect($action($data)->action)->toBe('added');
    expect($action($data)->action)->toBe('removed');

    $post = ForumPost::findOrFail($post->id);

    expect($post->likes_count)->toBe(0)
        ->and($post->dislikes_count)->toBe(0)
        ->and(ForumReaction::query()->where('user_id', 'voter')->exists())->toBeFalse();
});

it('switches reaction type without duplicating the user target row', function (): void {
    $post = ForumPost::factory()->create([
        'author_id' => 'author',
        'likes_count' => 0,
        'dislikes_count' => 0,
    ]);
    $action = app(ToggleForumReactionAction::class);

    $action(ForumReactionInput::fromValidated([
        'user_id' => 'voter',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));
    $result = $action(ForumReactionInput::fromValidated([
        'user_id' => 'voter',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Dislike,
    ]));

    $post = ForumPost::findOrFail($post->id);

    expect($result->action)->toBe('switched')
        ->and($post->likes_count)->toBe(0)
        ->and($post->dislikes_count)->toBe(1)
        ->and(ForumReaction::query()->where('user_id', 'voter')->count())->toBe(1)
        ->and(ForumReaction::query()->where('user_id', 'voter')->firstOrFail()->type)->toBe(ForumReactionType::Dislike);
});

it('rejects self reactions and non-reactable targets', function (): void {
    $post = ForumPost::factory()->create([
        'author_id' => 'author',
        'likes_count' => 0,
        'dislikes_count' => 0,
    ]);
    $thread = ForumThread::factory()->create();
    $action = app(ToggleForumReactionAction::class);

    expect(fn () => $action(ForumReactionInput::fromValidated([
        'user_id' => 'author',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ])))->toThrow(SelfReactionNotAllowedException::class, 'You cannot vote or react to your own content.');

    expect(fn () => $action(ForumReactionInput::fromValidated([
        'user_id' => 'voter',
        'reactable_type' => 'thread',
        'reactable_id' => $thread->id,
        'type' => ForumReactionType::Like,
    ])))->toThrow(UnsupportedTargetTypeException::class, 'Unsupported reactable type [thread].');

    expect(fn () => $action(ForumReactionInput::fromValidated([
        'user_id' => 'voter',
        'reactable_type' => 'post',
        'reactable_id' => 999999,
        'type' => ForumReactionType::Like,
    ])))->toThrow(ForumContentNotFoundException::class, 'Reactable target post #999999 not found.');

    $post = ForumPost::findOrFail($post->id);

    expect($post->likes_count)->toBe(0)
        ->and(ForumReaction::query()->count())->toBe(0);
});

it('separates vote and bookmark scopes so both coexist independently on posts, answers and comments', function (): void {
    $post = ForumPost::factory()->create(['author_id' => 'post-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $post->thread_id, 'author_id' => 'answer-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id, 'author_id' => 'comment-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $action = app(ToggleForumReactionAction::class);

    $likeResult = $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));
    $bookmarkResult = $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Bookmark,
    ]));

    $freshPost = ForumPost::findOrFail($post->id);

    expect($likeResult->action)->toBe('added')
        ->and($bookmarkResult->action)->toBe('added')
        ->and($freshPost->likes_count)->toBe(1)
        ->and($freshPost->dislikes_count)->toBe(0)
        ->and($freshPost->bookmarks_count)->toBe(1)
        ->and(ForumReaction::query()->where('user_id', 'member-1')->where('reactable_type', 'post')->where('reactable_id', $post->id)->count())->toBe(2)
        ->and(ForumReaction::query()->where('user_id', 'member-1')->where('scope', 'vote')->exists())->toBeTrue()
        ->and(ForumReaction::query()->where('user_id', 'member-1')->where('scope', 'bookmark')->exists())->toBeTrue();

    $switchVote = $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Dislike,
    ]));

    $freshPost = ForumPost::findOrFail($post->id);

    expect($switchVote->action)->toBe('switched')
        ->and($freshPost->likes_count)->toBe(0)
        ->and($freshPost->dislikes_count)->toBe(1)
        ->and($freshPost->bookmarks_count)->toBe(1)
        ->and(ForumReaction::query()->where('user_id', 'member-1')->where('reactable_type', 'post')->count())->toBe(2);

    $removeBookmark = $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Bookmark,
    ]));

    $freshPost = ForumPost::findOrFail($post->id);

    expect($removeBookmark->action)->toBe('removed')
        ->and($freshPost->dislikes_count)->toBe(1)
        ->and($freshPost->bookmarks_count)->toBe(0)
        ->and(ForumReaction::query()->where('user_id', 'member-1')->where('reactable_type', 'post')->count())->toBe(1);

    $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'answer',
        'reactable_id' => $answer->id,
        'type' => ForumReactionType::Bookmark,
    ]));
    $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'comment',
        'reactable_id' => $comment->id,
        'type' => ForumReactionType::Bookmark,
    ]));

    expect(ForumAnswer::findOrFail($answer->id)->bookmarks_count)->toBe(1)
        ->and(ForumComment::findOrFail($comment->id)->bookmarks_count)->toBe(1);

    $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'answer',
        'reactable_id' => $answer->id,
        'type' => ForumReactionType::Bookmark,
    ]));
    $action(ForumReactionInput::fromValidated([
        'user_id' => 'member-1',
        'reactable_type' => 'comment',
        'reactable_id' => $comment->id,
        'type' => ForumReactionType::Bookmark,
    ]));

    expect(ForumAnswer::findOrFail($answer->id)->bookmarks_count)->toBe(0)
        ->and(ForumComment::findOrFail($comment->id)->bookmarks_count)->toBe(0);
});

it('permits self-bookmarking with zero reputation while still forbidding self-voting', function (): void {
    $post = ForumPost::factory()->create(['author_id' => 'self-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $post->thread_id, 'author_id' => 'self-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id, 'author_id' => 'self-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $action = app(ToggleForumReactionAction::class);

    foreach ([['post', $post->id], ['answer', $answer->id], ['comment', $comment->id]] as [$type, $id]) {
        $added = $action(ForumReactionInput::fromValidated([
            'user_id' => 'self-author',
            'reactable_type' => $type,
            'reactable_id' => $id,
            'type' => ForumReactionType::Bookmark,
        ]));

        expect($added->action)->toBe('added')
            ->and($added->reaction?->scope)->toBe('bookmark');
    }

    expect(ForumPost::findOrFail($post->id)->bookmarks_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->bookmarks_count)->toBe(1)
        ->and(ForumComment::findOrFail($comment->id)->bookmarks_count)->toBe(1)
        ->and(ForumReputationLedger::query()->count())->toBe(0);

    foreach ([['post', $post->id], ['answer', $answer->id], ['comment', $comment->id]] as [$type, $id]) {
        $removed = $action(ForumReactionInput::fromValidated([
            'user_id' => 'self-author',
            'reactable_type' => $type,
            'reactable_id' => $id,
            'type' => ForumReactionType::Bookmark,
        ]));

        expect($removed->action)->toBe('removed');
    }

    expect(ForumPost::findOrFail($post->id)->bookmarks_count)->toBe(0)
        ->and(ForumAnswer::findOrFail($answer->id)->bookmarks_count)->toBe(0)
        ->and(ForumComment::findOrFail($comment->id)->bookmarks_count)->toBe(0)
        ->and(ForumReputationLedger::query()->count())->toBe(0);

    foreach ([['post', $post->id], ['answer', $answer->id], ['comment', $comment->id]] as [$type, $id]) {
        expect(fn () => $action(ForumReactionInput::fromValidated([
            'user_id' => 'self-author',
            'reactable_type' => $type,
            'reactable_id' => $id,
            'type' => ForumReactionType::Like,
        ])))->toThrow(SelfReactionNotAllowedException::class, 'You cannot vote or react to your own content.');

        expect(fn () => $action(ForumReactionInput::fromValidated([
            'user_id' => 'self-author',
            'reactable_type' => $type,
            'reactable_id' => $id,
            'type' => ForumReactionType::Dislike,
        ])))->toThrow(SelfReactionNotAllowedException::class, 'You cannot vote or react to your own content.');
    }
});

it('awards like_received per distinct voter and wires like_given for each voter', function (): void {
    $post = ForumPost::factory()->create(['author_id' => 'post-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $post->thread_id, 'author_id' => 'answer-author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $action = app(ToggleForumReactionAction::class);

    $action(ForumReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));
    $action(ForumReactionInput::fromValidated([
        'user_id' => 'voter-2',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));
    $action(ForumReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'answer',
        'reactable_id' => $answer->id,
        'type' => ForumReactionType::Like,
    ]));

    expect((int) ForumReputationLedger::query()->user('post-author')->sum('points'))->toBe(10)
        ->and((int) ForumReputationLedger::query()->user('answer-author')->sum('points'))->toBe(5)
        ->and((int) ForumReputationLedger::query()->user('voter-1')->sum('points'))->toBe(2)
        ->and((int) ForumReputationLedger::query()->user('voter-2')->sum('points'))->toBe(1);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'post-author',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'post-author',
        'actor_id' => 'voter-2',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'voter-1',
        'actor_id' => 'voter-1',
        'points' => 1,
        'action' => 'like_given',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]);
});

it('restores author and voter net reputation cleanly across like-unlike-relike and vote switches', function (): void {
    $post = ForumPost::factory()->create(['author_id' => 'author', 'likes_count' => 0, 'dislikes_count' => 0]);
    $action = app(ToggleForumReactionAction::class);

    $like = ForumReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]);
    $dislike = ForumReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Dislike,
    ]);

    $action($like);
    expect((int) ForumReputationLedger::query()->user('author')->sum('points'))->toBe(5)
        ->and((int) ForumReputationLedger::query()->user('voter-1')->sum('points'))->toBe(1);

    $action($like);
    expect((int) ForumReputationLedger::query()->user('author')->sum('points'))->toBe(0)
        ->and((int) ForumReputationLedger::query()->user('voter-1')->sum('points'))->toBe(0);

    $action($like);
    expect((int) ForumReputationLedger::query()->user('author')->sum('points'))->toBe(5)
        ->and((int) ForumReputationLedger::query()->user('voter-1')->sum('points'))->toBe(1)
        ->and(ForumReputationLedger::query()->user('author')->count())->toBe(3)
        ->and(ForumReputationLedger::query()->user('voter-1')->count())->toBe(3);

    $action($dislike);
    expect((int) ForumReputationLedger::query()->user('author')->sum('points'))->toBe(-2)
        ->and((int) ForumReputationLedger::query()->user('voter-1')->sum('points'))->toBe(0);

    $action($like);
    expect((int) ForumReputationLedger::query()->user('author')->sum('points'))->toBe(5)
        ->and((int) ForumReputationLedger::query()->user('voter-1')->sum('points'))->toBe(1);
});
