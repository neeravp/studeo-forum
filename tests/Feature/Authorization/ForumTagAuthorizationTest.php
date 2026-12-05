<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Forum\Actions\DeleteForumTagAction;
use Studeo\Forum\Actions\SaveForumTagAction;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Tests\Support\RecordingDenyAuthorizer;

it('uses tag create, update and delete abilities for tag operations', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $data = ForumTagInput::fromValidated(['name' => 'Protected tag', 'slug' => 'protected-tag']);
    $tag = ForumTag::factory()->create(['name' => 'Original tag', 'slug' => 'original-tag']);

    expect(fn () => app(SaveForumTagAction::class)($data, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveForumTagAction::class)($data, 'moderator', $tag))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteForumTagAction::class)($tag, 'moderator'))
        ->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(3)
        ->and($authorizer->contexts[0]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::TagCreate)
        ->and($authorizer->contexts[0]->subject)->toBeNull()
        ->and($authorizer->contexts[1]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[1]->ability)->toBe(ForumAbility::TagUpdate)
        ->and($authorizer->contexts[1]->subject)->toBe($tag->id)
        ->and($authorizer->contexts[2]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[2]->ability)->toBe(ForumAbility::TagDelete)
        ->and($authorizer->contexts[2]->subject)->toBe($tag->id)
        ->and(ForumTag::query()->count())->toBe(1)
        ->and($tag->fresh()?->name)->toBe('Original tag')
        ->and($tag->fresh()?->slug)->toBe('original-tag');
});
