<?php

declare(strict_types=1);

use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Models\ForumChannel;

it('creates a channel with a generated slug and default values', function () {
    $channel = app(SaveForumChannelAction::class)(ForumChannelInput::fromValidated([
        'name' => 'PMP Certification Q&A',
    ]), 'moderator');

    expect($channel)->toBeInstanceOf(ForumChannel::class)
        ->and($channel->name)->toBe('PMP Certification Q&A')
        ->and($channel->slug)->toBe('pmp-certification-qa')
        ->and($channel->description)->toBeNull()
        ->and($channel->order)->toBe(0);

    forumDatabaseHas('forum_channels', [
        'id' => $channel->id,
        'name' => 'PMP Certification Q&A',
        'slug' => 'pmp-certification-qa',
        'description' => null,
        'order' => 0,
    ]);
});

it('creates a channel with an explicit slug and supplied metadata', function () {
    $channel = app(SaveForumChannelAction::class)(ForumChannelInput::fromValidated([
        'name' => 'Project Management Office',
        'slug' => 'pmo',
        'description' => 'Questions and guidance for PMO practice.',
        'order' => 3,
    ]), 'moderator');

    expect($channel->slug)->toBe('pmo')
        ->and($channel->description)->toBe('Questions and guidance for PMO practice.')
        ->and($channel->order)->toBe(3);

    forumDatabaseHas('forum_channels', [
        'id' => $channel->id,
        'slug' => 'pmo',
        'order' => 3,
    ]);
});

it('updates channel metadata while preserving or replacing the slug explicitly', function () {
    $action = app(SaveForumChannelAction::class);
    $channel = $action(ForumChannelInput::fromValidated([
        'name' => 'Agile Practice',
        'slug' => 'agile-practice',
        'description' => 'Initial description',
        'order' => 1,
    ]), 'moderator');

    $preserved = $action(ForumChannelInput::fromValidated([
        'name' => 'Agile Delivery Practice',
        'description' => 'Updated description',
        'order' => 2,
    ]), 'moderator', $channel);

    expect($preserved->name)->toBe('Agile Delivery Practice')
        ->and($preserved->slug)->toBe('agile-practice')
        ->and($preserved->description)->toBe('Updated description')
        ->and($preserved->order)->toBe(2);

    $replaced = $action(ForumChannelInput::fromValidated([
        'name' => 'Agile Delivery Practice',
        'slug' => 'agile-delivery',
    ]), 'moderator', $preserved);

    expect($replaced->slug)->toBe('agile-delivery');

    forumDatabaseHas('forum_channels', [
        'id' => $channel->id,
        'name' => 'Agile Delivery Practice',
        'slug' => 'agile-delivery',
        'description' => null,
        'order' => 0,
    ]);
});
