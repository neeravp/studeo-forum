<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumAnswerAction;
use Studeo\Forum\Actions\DeleteForumCommentAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\LockForumThreadAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Actions\PinForumThreadAction;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Actions\ToggleForumThreadEnabledAction;
use Studeo\Forum\Actions\UnmarkBestAnswerAction;
use Studeo\Forum\Actions\UpdateForumAnswerAction;
use Studeo\Forum\Actions\UpdateForumCommentAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Tests\Support\RecordingDenyAuthorizer;

it('fails closed when the host authorizer denies thread creation', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    expect(fn () => app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => 1,
        'author_id' => 'user-1',
        'title' => 'A protected thread',
        'body' => 'This should not be created.',
    ])))->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(1)
        ->and($authorizer->contexts[0]->actorId)->toBe('user-1')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::ThreadCreate)
        ->and($authorizer->contexts[0]->subject)->toBe(1)
        ->and(ForumThread::query()->count())->toBe(0);
});

it('fails closed when the host authorizer denies answer creation', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    expect(fn () => app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => 1,
        'author_id' => 'user-1',
        'body' => 'This answer should not be created.',
    ])))->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(1)
        ->and($authorizer->contexts[0]->actorId)->toBe('user-1')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::AnswerCreate)
        ->and($authorizer->contexts[0]->subject)->toBe(1)
        ->and(ForumAnswer::query()->count())->toBe(0);
});

it('fails closed when the host authorizer denies comment creation', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    expect(fn () => app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => 1,
        'author_id' => 'user-1',
        'body' => 'This should not be created.',
    ])))->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(1)
        ->and($authorizer->contexts[0]->actorId)->toBe('user-1')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::CommentCreate)
        ->and($authorizer->contexts[0]->subject)->toBe(1);
});

it('uses target-specific abilities when the host authorizer denies reactions', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $action = app(ToggleForumReactionAction::class);

    expect(fn () => $action(ForumReactionInput::fromValidated([
        'user_id' => 'user-1',
        'reactable_type' => 'post',
        'reactable_id' => 1,
        'type' => ForumReactionType::Like,
    ])))->toThrow(AuthorizationException::class)
        ->and(fn () => $action(ForumReactionInput::fromValidated([
            'user_id' => 'user-1',
            'reactable_type' => 'answer',
            'reactable_id' => 1,
            'type' => ForumReactionType::Like,
        ])))->toThrow(AuthorizationException::class)
        ->and(fn () => $action(ForumReactionInput::fromValidated([
            'user_id' => 'user-1',
            'reactable_type' => 'comment',
            'reactable_id' => 1,
            'type' => ForumReactionType::Like,
        ])))->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(3)
        ->and($authorizer->contexts[0]->actorId)->toBe('user-1')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::PostReact)
        ->and($authorizer->contexts[0]->subject)->toBe(1)
        ->and($authorizer->contexts[1]->ability)->toBe(ForumAbility::AnswerReact)
        ->and($authorizer->contexts[1]->subject)->toBe(1)
        ->and($authorizer->contexts[2]->ability)->toBe(ForumAbility::CommentReact)
        ->and($authorizer->contexts[2]->subject)->toBe(1);
});

it('denies thread pin and lock state changes through their canonical abilities', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $thread = ForumThread::factory()->create();

    expect(fn () => app(PinForumThreadAction::class)($thread, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(LockForumThreadAction::class)($thread, 'moderator'))
        ->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(2)
        ->and($authorizer->contexts[0]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::ThreadPin)
        ->and($authorizer->contexts[0]->subject)->toBe($thread->id)
        ->and($authorizer->contexts[1]->ability)->toBe(ForumAbility::ThreadLock)
        ->and($authorizer->contexts[1]->subject)->toBe($thread->id);
});

it('denies thread update, delete and best-answer state changes', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $thread = ForumThread::factory()->create();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);
    $data = ForumThreadInput::fromValidated([
        'channel_id' => $thread->channel_id,
        'author_id' => 'thread-author',
        'title' => 'Updated title',
        'body' => 'Updated body',
    ]);

    expect(fn () => app(UpdateForumThreadAction::class)($thread, $data, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteForumThreadAction::class)($thread, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(MarkBestAnswerAction::class)($thread, $answer, 'moderator'))
        ->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(3)
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::ThreadUpdate)
        ->and($authorizer->contexts[1]->ability)->toBe(ForumAbility::ThreadDelete)
        ->and($authorizer->contexts[2]->ability)->toBe(ForumAbility::ThreadUpdate)
        ->and($authorizer->contexts[0]->subject)->toBe($thread->id)
        ->and($authorizer->contexts[1]->subject)->toBe($thread->id)
        ->and($authorizer->contexts[2]->subject)->toBe($thread->id);
});

it('denies thread enable, unmark best answer, and answer or comment update/delete actions', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();
    $answer = ForumAnswer::factory()->create(['thread_id' => $thread->id]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id]);

    expect(fn () => app(ToggleForumThreadEnabledAction::class)($thread, 'moderator', false))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(UnmarkBestAnswerAction::class)($thread, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateForumAnswerAction::class)($answer, 'Updated body', 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteForumAnswerAction::class)($answer, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateForumCommentAction::class)($comment, 'Updated comment', 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteForumCommentAction::class)($comment, 'moderator'))
        ->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(6)
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::ThreadEnable)
        ->and($authorizer->contexts[0]->subject)->toBe($thread->id)
        ->and($authorizer->contexts[1]->ability)->toBe(ForumAbility::ThreadUpdate)
        ->and($authorizer->contexts[1]->subject)->toBe($thread->id)
        ->and($authorizer->contexts[2]->ability)->toBe(ForumAbility::AnswerUpdate)
        ->and($authorizer->contexts[2]->subject)->toBe($answer->id)
        ->and($authorizer->contexts[3]->ability)->toBe(ForumAbility::AnswerDelete)
        ->and($authorizer->contexts[3]->subject)->toBe($answer->id)
        ->and($authorizer->contexts[4]->ability)->toBe(ForumAbility::CommentUpdate)
        ->and($authorizer->contexts[4]->subject)->toBe($comment->id)
        ->and($authorizer->contexts[5]->ability)->toBe(ForumAbility::CommentDelete)
        ->and($authorizer->contexts[5]->subject)->toBe($comment->id);
});
