<?php

declare(strict_types=1);

use Studeo\Forum\Support\Tables;

afterEach(function (): void {
    config()->set('forum.table_prefix', 'forum_');
    config()->set('forum.tables', [
        'channels' => 'channels',
        'tags' => 'tags',
        'threads' => 'threads',
        'thread_tag' => 'thread_tag',
        'posts' => 'posts',
        'answers' => 'answers',
        'comments' => 'comments',
        'reactions' => 'reactions',
        'flags' => 'flags',
        'reputation_ledgers' => 'reputation_ledgers',
        'user_suspensions' => 'user_suspensions',
        'custom_abilities' => 'custom_abilities',
        'slug_redirects' => 'slug_redirects',
        'images' => 'images',
    ]);
});

it('resolves all default table names with the forum prefix', function (): void {
    $expected = [
        'channels' => 'forum_channels',
        'tags' => 'forum_tags',
        'threads' => 'forum_threads',
        'thread_tag' => 'forum_thread_tag',
        'posts' => 'forum_posts',
        'answers' => 'forum_answers',
        'comments' => 'forum_comments',
        'reactions' => 'forum_reactions',
        'flags' => 'forum_flags',
        'reputation_ledgers' => 'forum_reputation_ledgers',
        'user_suspensions' => 'forum_user_suspensions',
        'custom_abilities' => 'forum_custom_abilities',
        'slug_redirects' => 'forum_slug_redirects',
        'images' => 'forum_images',
    ];

    expect(Tables::KEYS)->toBe(array_keys($expected));

    foreach ($expected as $key => $table) {
        expect(Tables::name($key))->toBe($table);
    }
});

it('applies custom prefixes and per-table suffix overrides with safe fallbacks', function (): void {
    config()->set('forum.table_prefix', 'community_');
    config()->set('forum.tables.channels', 'boards');

    expect(Tables::name('channels'))->toBe('community_boards')
        ->and(Tables::name('threads'))->toBe('community_threads');

    config()->set('forum.table_prefix', '');
    expect(Tables::name('channels'))->toBe('boards')
        ->and(Tables::name('tags'))->toBe('tags');

    config()->set('forum.table_prefix', 123);
    config()->set('forum.tables.channels', '');
    config()->set('forum.tables.tags', ['invalid']);

    expect(Tables::name('channels'))->toBe('forum_channels')
        ->and(Tables::name('tags'))->toBe('forum_tags');
});

it('refuses unknown table keys', function (): void {
    expect(fn () => Tables::name('unknown_table'))
        ->toThrow(InvalidArgumentException::class, 'channels, tags');
});

it('builds deterministic bounded index names across index types and truncates with a hash', function (): void {
    expect(Tables::MAX_INDEX_NAME_LENGTH)->toBe(63);

    expect(Tables::indexName('threads', ['channel-id'], 'foreign'))
        ->toBe('forum_threads_channel_id_foreign')
        ->and(Tables::indexName('custom_abilities', ['key.namespace'], 'check'))
        ->toBe('forum_custom_abilities_key_namespace_check');

    config()->set('forum.table_prefix', 'studeo_custom_long_prefix_2026_');

    $first = Tables::indexName('reputation_ledgers', ['very_long_alpha_column_name_one'], 'index');
    $second = Tables::indexName('reputation_ledgers', ['very_long_alpha_column_name_two'], 'index');

    expect($first)->toBe(Tables::indexName('reputation_ledgers', ['very_long_alpha_column_name_one'], 'index'))
        ->and(strlen($first))->toBe(63)
        ->and(strlen($second))->toBe(63)
        ->and(substr($first, 0, 54))->toBe(substr($second, 0, 54))
        ->and($first)->not->toBe($second)
        ->and($first)->toMatch('/\A[a-z0-9_]{54}_[a-f0-9]{8}\z/');
});

it('refuses empty column lists or unsupported index types', function (): void {
    expect(fn () => Tables::indexName('threads', [], 'index'))
        ->toThrow(InvalidArgumentException::class, 'column')
        ->and(fn () => Tables::indexName('threads', ['slug'], 'primary'))
        ->toThrow(InvalidArgumentException::class, 'index type');
});
