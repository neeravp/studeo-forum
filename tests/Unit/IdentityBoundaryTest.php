<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Models\ForumPost;

it('stores opaque UUID and ULID-compatible author identifiers', function (): void {
    $uuid = '550e8400-e29b-41d4-a716-446655440000';
    $post = ForumPost::factory()->create(['author_id' => $uuid]);

    expect($post->author_id)->toBe($uuid)
        ->and($post->getAuthorId())->toBe($uuid);
});

it('accepts string author identifiers in public data objects', function (): void {
    $data = ForumCommentInput::fromValidated([
        'post_id' => 1,
        'author_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        'body' => 'A comment from a ULID identity.',
    ]);

    expect($data->author_id)->toBe('01ARZ3NDEKTSV4RRFFQ69G5FAV');
});

it('uses string columns for external identity fields', function (): void {
    expect(Schema::getColumnType('forum_posts', 'author_id'))->toBeIn(['string', 'varchar'])
        ->and(Schema::getColumnType('forum_answers', 'author_id'))->toBeIn(['string', 'varchar'])
        ->and(Schema::getColumnType('forum_comments', 'author_id'))->toBeIn(['string', 'varchar'])
        ->and(Schema::getColumnType('forum_reactions', 'user_id'))->toBeIn(['string', 'varchar'])
        ->and(Schema::getColumnType('forum_flags', 'user_id'))->toBeIn(['string', 'varchar'])
        ->and(Schema::getColumnType('forum_reputation_ledgers', 'user_id'))->toBeIn(['string', 'varchar'])
        ->and(Schema::getColumnType('forum_user_suspensions', 'user_id'))->toBeIn(['string', 'varchar']);
});
