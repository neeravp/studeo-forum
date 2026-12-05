<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Contracts\ForumReactableContract;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;

it('separates root questions, answers and flat comments without comment nesting', function (): void {
    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();

    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => '101',
        'body' => 'A full Markdown answer.',
    ]));

    $questionComment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => '102',
        'body' => 'Clarification on the question.',
    ]));

    $answerComment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'answer_id' => $answer->id,
        'author_id' => '103',
        'body' => '@101 Thanks for the explanation.',
    ]));

    expect($answer)->toBeInstanceOf(ForumAnswer::class)
        ->and($questionComment)->toBeInstanceOf(ForumComment::class)
        ->and($questionComment->answer_id)->toBeNull()
        ->and($answerComment)->toBeInstanceOf(ForumComment::class)
        ->and($answerComment->post_id)->toBe($post->id)
        ->and($answerComment->answer_id)->toBe($answer->id)
        ->and(Schema::hasColumn('forum_comments', 'parent_id'))->toBeFalse()
        ->and(Schema::hasColumn('forum_posts', 'is_best_answer'))->toBeFalse();
});

it('makes posts, answers and comments reactable while keeping threads non-reactable', function (): void {
    expect((new ReflectionClass(ForumPost::class))->implementsInterface(ForumReactableContract::class))->toBeTrue()
        ->and((new ReflectionClass(ForumAnswer::class))->implementsInterface(ForumReactableContract::class))->toBeTrue()
        ->and((new ReflectionClass(ForumComment::class))->implementsInterface(ForumReactableContract::class))->toBeTrue()
        ->and((new ReflectionClass(ForumThread::class))->implementsInterface(ForumReactableContract::class))->toBeFalse();
});

it('does not retain legacy reply actions', function (): void {
    expect(class_exists('Studeo\\Forum\\Actions\\PostThreadReplyAction'))->toBeFalse()
        ->and(class_exists('Studeo\\Forum\\Actions\\AddNestedCommentAction'))->toBeFalse();
});
