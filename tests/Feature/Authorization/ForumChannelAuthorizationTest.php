<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Forum\Actions\DeleteForumChannelAction;
use Studeo\Forum\Actions\PinForumChannelAction;
use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Actions\ToggleForumChannelEnabledAction;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Tests\Support\RecordingDenyAuthorizer;

it('uses channel create, update, delete, pin and enable abilities for channel operations', function (): void {
    $authorizer = new RecordingDenyAuthorizer;
    app()->instance(ForumAuthorizer::class, $authorizer);

    $data = ForumChannelInput::fromValidated(['name' => 'Protected channel']);
    $channel = ForumChannel::factory()->create();

    expect(fn () => app(SaveForumChannelAction::class)($data, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveForumChannelAction::class)($data, 'moderator', $channel))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteForumChannelAction::class)($channel, 'moderator'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(PinForumChannelAction::class)($channel, 'moderator', true))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ToggleForumChannelEnabledAction::class)($channel, 'moderator', false))
        ->toThrow(AuthorizationException::class);

    expect($authorizer->contexts)->toHaveCount(5)
        ->and($authorizer->contexts[0]->actorId)->toBe('moderator')
        ->and($authorizer->contexts[0]->ability)->toBe(ForumAbility::ChannelCreate)
        ->and($authorizer->contexts[0]->subject)->toBeNull()
        ->and($authorizer->contexts[1]->ability)->toBe(ForumAbility::ChannelUpdate)
        ->and($authorizer->contexts[1]->subject)->toBe($channel->id)
        ->and($authorizer->contexts[2]->ability)->toBe(ForumAbility::ChannelDelete)
        ->and($authorizer->contexts[2]->subject)->toBe($channel->id)
        ->and($authorizer->contexts[3]->ability)->toBe(ForumAbility::ChannelPin)
        ->and($authorizer->contexts[3]->subject)->toBe($channel->id)
        ->and($authorizer->contexts[4]->ability)->toBe(ForumAbility::ChannelEnable)
        ->and($authorizer->contexts[4]->subject)->toBe($channel->id);
});
