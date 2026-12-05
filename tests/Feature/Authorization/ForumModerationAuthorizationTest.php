<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\ModerateForumContentAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Actions\UnsuspendForumUserAction;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Tests\Support\RecordingDenyAuthorizer;

it('uses target-specific canonical abilities for flagging, moderation and suspension', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $post = ForumPost::factory()->create();
    $answer = ForumAnswer::factory()->create(['thread_id' => $post->thread_id]);
    $comment = ForumComment::factory()->create(['post_id' => $post->id]);

    expect(fn () => app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'reporter',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
    ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
            'user_id' => 'reporter',
            'flaggable_type' => 'answer',
            'flaggable_id' => $answer->id,
            'reason' => ForumFlagReason::Spam,
        ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
            'user_id' => 'reporter',
            'flaggable_type' => 'comment',
            'flaggable_id' => $comment->id,
            'reason' => ForumFlagReason::Spam,
        ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ModerateForumContentAction::class)($post, ForumPostStatus::Active, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ModerateForumContentAction::class)($answer, ForumPostStatus::Active, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ModerateForumContentAction::class)($comment, ForumPostStatus::Active, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SuspendForumUserAction::class)('target-user', 'Abuse', 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(UnsuspendForumUserAction::class)('target-user', 'moderator'))
        ->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(8)
        ->and($authorizer->contexts[0]->actorId)->toBe('reporter')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::PostFlag)
        ->and($authorizer->contexts[0]->subject)->toBe($post->id)
        ->and($authorizer->contexts[1]->ability)->toBe(ForumAbility::AnswerFlag)
        ->and($authorizer->contexts[1]->subject)->toBe($answer->id)
        ->and($authorizer->contexts[2]->ability)->toBe(ForumAbility::CommentFlag)
        ->and($authorizer->contexts[2]->subject)->toBe($comment->id)
        ->and($authorizer->contexts[3]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[3]->ability)->toBe(ForumAbility::PostModerate)
        ->and($authorizer->contexts[3]->subject)->toBe($post->id)
        ->and($authorizer->contexts[4]->ability)->toBe(ForumAbility::AnswerModerate)
        ->and($authorizer->contexts[4]->subject)->toBe($answer->id)
        ->and($authorizer->contexts[5]->ability)->toBe(ForumAbility::CommentModerate)
        ->and($authorizer->contexts[5]->subject)->toBe($comment->id)
        ->and($authorizer->contexts[6]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[6]->ability)->toBe(ForumAbility::UserSuspend)
        ->and($authorizer->contexts[6]->subject)->toBe('target-user')
        ->and($authorizer->contexts[7]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[7]->ability)->toBe(ForumAbility::UserSuspend)
        ->and($authorizer->contexts[7]->subject)->toBe('target-user');
});
