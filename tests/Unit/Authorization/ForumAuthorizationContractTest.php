<?php

declare(strict_types=1);

use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Support\DenyAllForumAuthorizer;

it('exposes the stable canonical ability values', function (): void {
    expect(array_map(static fn (ForumAbility $ability): string => $ability->value, ForumAbility::cases()))
        ->toBe([
            'forum.channel.create',
            'forum.channel.update',
            'forum.channel.delete',
            'forum.channel.pin',
            'forum.channel.enable',
            'forum.tag.create',
            'forum.tag.update',
            'forum.tag.delete',
            'forum.thread.create',
            'forum.thread.update',
            'forum.thread.delete',
            'forum.thread.pin',
            'forum.thread.lock',
            'forum.thread.enable',
            'forum.post.create',
            'forum.post.update',
            'forum.post.delete',
            'forum.post.react',
            'forum.post.flag',
            'forum.post.moderate',
            'forum.answer.create',
            'forum.answer.update',
            'forum.answer.delete',
            'forum.answer.react',
            'forum.answer.flag',
            'forum.answer.moderate',
            'forum.comment.create',
            'forum.comment.update',
            'forum.comment.delete',
            'forum.comment.react',
            'forum.comment.flag',
            'forum.comment.moderate',
            'forum.user.suspend',
        ])
        ->and(ForumAbility::tryFrom('forum.reply.create'))->toBeNull();
});

it('carries scalar actor context and an optional subject to the host authorizer', function (): void {
    $context = new ForumAuthorizationContext(
        actorId: '01JAS3Q9P6Y8M4K2N7V5X0C1AB',
        ability: ForumAbility::CommentReact,
        subject: 42,
    );

    $authorizer = new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return $context->actorId === '01JAS3Q9P6Y8M4K2N7V5X0C1AB'
                && $context->ability === ForumAbility::CommentReact
                && $context->subject === 42;
        }
    };

    expect($context->actorId)->toBe('01JAS3Q9P6Y8M4K2N7V5X0C1AB')
        ->and($context->ability)->toBe(ForumAbility::CommentReact)
        ->and($context->subject)->toBe(42)
        ->and($authorizer->allows($context))->toBeTrue();
});

it('fails closed in the default deny-all authorizer', function (): void {
    $authorizer = new DenyAllForumAuthorizer;

    expect($authorizer->allows(new ForumAuthorizationContext(
        actorId: '01JAS3Q9P6Y8M4K2N7V5X0C1AB',
        ability: ForumAbility::ThreadCreate,
        subject: 1,
    )))->toBeFalse();
});
