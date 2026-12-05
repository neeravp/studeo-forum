<?php

declare(strict_types=1);

use Studeo\Forum\Actions\SaveForumTagAction;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Models\ForumTag;

it('creates a tag with a generated slug', function () {
    $tag = app(SaveForumTagAction::class)(ForumTagInput::fromValidated([
        'name' => 'Project Management Office',
    ]), 'moderator');

    expect($tag)->toBeInstanceOf(ForumTag::class)
        ->and($tag->name)->toBe('Project Management Office')
        ->and($tag->slug)->toBe('project-management-office');

    forumDatabaseHas('forum_tags', [
        'id' => $tag->id,
        'name' => 'Project Management Office',
        'slug' => 'project-management-office',
    ]);
});

it('creates a tag with an explicit slug', function () {
    $tag = app(SaveForumTagAction::class)(ForumTagInput::fromValidated([
        'name' => 'Project Management Office',
        'slug' => 'pmo',
    ]), 'moderator');

    expect($tag->slug)->toBe('pmo');

    forumDatabaseHas('forum_tags', [
        'id' => $tag->id,
        'slug' => 'pmo',
    ]);
});

it('updates a tag while preserving or replacing the slug explicitly', function () {
    $action = app(SaveForumTagAction::class);
    $tag = $action(ForumTagInput::fromValidated([
        'name' => 'Agile Practice',
        'slug' => 'agile-practice',
    ]), 'moderator');

    $preserved = $action(ForumTagInput::fromValidated([
        'name' => 'Agile Delivery Practice',
    ]), 'moderator', $tag);

    expect($preserved->name)->toBe('Agile Delivery Practice')
        ->and($preserved->slug)->toBe('agile-practice');

    $replaced = $action(ForumTagInput::fromValidated([
        'name' => 'Agile Delivery Practice',
        'slug' => 'agile-delivery',
    ]), 'moderator', $preserved);

    expect($replaced->slug)->toBe('agile-delivery');

    forumDatabaseHas('forum_tags', [
        'id' => $tag->id,
        'name' => 'Agile Delivery Practice',
        'slug' => 'agile-delivery',
    ]);
});
