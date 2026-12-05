<?php

declare(strict_types=1);

use Studeo\Forum\Screens;

afterEach(function (): void {
    config()->set('forum.screens.prefix', '/forum');
});

it('exposes the canonical screen map with names, paths, requirements, and transitions', function (): void {
    $screens = Screens::all();

    expect(array_keys($screens))->toBe([
        'index',
        'channel',
        'tag',
        'search',
        'thread.show',
        'thread.create',
        'thread.edit',
        'bookmarks',
        'leaderboard',
        'moderation',
        'channels.manage',
        'tags.manage',
    ])
        ->and(Screens::name('index'))->toBe('forum.screens.index')
        ->and(Screens::path('index'))->toBe('/forum')
        ->and(Screens::requires('index'))->toBe(['read'])
        ->and(Screens::then('index', 'store'))->toBeNull()
        ->and(Screens::name('thread.show'))->toBe('forum.screens.thread.show')
        ->and(Screens::path('thread.show'))->toBe('/forum/threads/{thread}')
        ->and(Screens::then('thread.show', 'destroy'))->toBe('index')
        ->and(Screens::name('thread.create'))->toBe('forum.screens.thread.create')
        ->and(Screens::requires('thread.create'))->toBe(['auth'])
        ->and(Screens::then('thread.create', 'store'))->toBe('thread.show')
        ->and(Screens::then('thread.edit', 'update'))->toBe('thread.show')
        ->and(Screens::then('thread.edit', 'destroy'))->toBe('index');
});

it('derives guest access and authentication flags from forum.guest_access.allow_reading', function (): void {
    config()->set('forum.guest_access.allow_reading', true);

    expect(Screens::allowsGuest('index'))->toBeTrue()
        ->and(Screens::requiresAuth('index'))->toBeFalse()
        ->and(Screens::allowsGuest('thread.show'))->toBeTrue()
        ->and(Screens::allowsGuest('leaderboard'))->toBeTrue()
        ->and(Screens::allowsGuest('thread.create'))->toBeFalse()
        ->and(Screens::requiresAuth('thread.create'))->toBeTrue()
        ->and(Screens::allowsGuest('bookmarks'))->toBeFalse()
        ->and(Screens::allowsGuest('moderation'))->toBeFalse();

    config()->set('forum.guest_access.allow_reading', false);

    expect(Screens::allowsGuest('index'))->toBeFalse()
        ->and(Screens::requiresAuth('index'))->toBeTrue()
        ->and(Screens::allowsGuest('thread.show'))->toBeFalse()
        ->and(Screens::requiresAuth('thread.show'))->toBeTrue()
        ->and(Screens::allowsGuest('thread.create'))->toBeFalse();
});

it('throws InvalidArgumentException for unknown screen keys', function (): void {
    expect(fn () => Screens::name('unknown.screen'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::path('unknown.screen'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::requires('unknown.screen'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::then('unknown.screen', 'store'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::allowsGuest('unknown.screen'))->toThrow(InvalidArgumentException::class);
});

it('normalizes configurable screen prefixes across path(), all(), and pathFor()', function (): void {
    expect(Screens::prefix())->toBe('/forum');

    config()->set('forum.screens.prefix', '/community');
    expect(Screens::prefix())->toBe('/community')
        ->and(Screens::path('index'))->toBe('/community')
        ->and(Screens::path('thread.show'))->toBe('/community/threads/{thread}')
        ->and(Screens::all()['channel']['path'])->toBe('/community/channels/{channel}');

    config()->set('forum.screens.prefix', 'community/');
    expect(Screens::prefix())->toBe('/community');

    config()->set('forum.screens.prefix', '/app//community/');
    expect(Screens::prefix())->toBe('/app/community')
        ->and(Screens::path('leaderboard'))->toBe('/app/community/leaderboard');

    config()->set('forum.screens.prefix', '');
    expect(Screens::prefix())->toBe('/')
        ->and(Screens::path('index'))->toBe('/')
        ->and(Screens::path('thread.show'))->toBe('/threads/{thread}');

    config()->set('forum.screens.prefix', '/');
    expect(Screens::prefix())->toBe('/');

    config()->set('forum.screens.prefix', 123);
    expect(Screens::prefix())->toBe('/forum');

    config()->set('forum.screens.prefix', ['invalid']);
    expect(Screens::prefix())->toBe('/forum');
});

it('builds parameter-substituted paths via pathFor() with explicit prefix overrides', function (): void {
    config()->set('forum.screens.prefix', '/forum');

    expect(Screens::pathFor('index'))->toBe('/forum')
        ->and(Screens::pathFor('thread.show', ['thread' => 'my-slug']))->toBe('/forum/threads/my-slug')
        ->and(Screens::pathFor('channel', ['channel' => 'a b/c']))->toBe('/forum/channels/a%20b%2Fc')
        ->and(Screens::pathFor('thread.show', ['thread' => 'my-slug'], '/help'))->toBe('/help/threads/my-slug')
        ->and(Screens::pathFor('thread.show', ['thread' => 'my-slug'], '/'))->toBe('/threads/my-slug')
        ->and(fn () => Screens::pathFor('thread.show'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::pathFor('thread.show', ['thread' => '   ']))->toThrow(InvalidArgumentException::class);
});

it('rejects schemes, dot-segment traversal, query strings, backslashes, and control characters in prefixes and parameters', function (): void {
    foreach ([
        'https://evil.com/forum',
        'http://evil.com',
        'javascript:alert(1)',
        '/forum/../admin',
        '../admin',
        '.',
        '/forum?next=evil',
        '/forum#fragment',
        '/forum\\admin',
        "/forum\r\nX-Injected: 1",
        "/forum\0bad",
    ] as $unsafePrefix) {
        expect(fn () => Screens::prefix($unsafePrefix))->toThrow(InvalidArgumentException::class);
    }

    foreach (['.', '..', "bad\r\nslug", "bad\nslug", "bad\0slug"] as $unsafeParameter) {
        expect(fn () => Screens::pathFor('thread.show', ['thread' => $unsafeParameter]))->toThrow(InvalidArgumentException::class);
    }
});
