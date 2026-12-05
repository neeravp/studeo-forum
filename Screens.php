<?php

declare(strict_types=1);

namespace Studeo\Forum;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Canonical screen metadata map shared across optional frontend integrations for parity.
 */
final class Screens
{
    private const string PREFIX = 'forum.screens.';

    private const string DEFAULT_PATH_PREFIX = '/forum';

    /**
     * @var array<string, array{path: string, requires: list<string>, then: array<string, string>}>
     */
    private const array SCREENS = [
        'index' => ['path' => '', 'requires' => ['read'], 'then' => []],
        'channel' => ['path' => '/channels/{channel}', 'requires' => ['read'], 'then' => []],
        'tag' => ['path' => '/tags/{tag}', 'requires' => ['read'], 'then' => []],
        'search' => ['path' => '/search', 'requires' => ['read'], 'then' => []],
        'thread.show' => ['path' => '/threads/{thread}', 'requires' => ['read'], 'then' => ['destroy' => 'index']],
        'thread.create' => ['path' => '/threads/create', 'requires' => ['auth'], 'then' => ['store' => 'thread.show']],
        'thread.edit' => ['path' => '/threads/{thread}/edit', 'requires' => ['auth'], 'then' => ['update' => 'thread.show', 'destroy' => 'index']],
        'bookmarks' => ['path' => '/bookmarks', 'requires' => ['auth'], 'then' => []],
        'leaderboard' => ['path' => '/leaderboard', 'requires' => ['read'], 'then' => []],
        'moderation' => ['path' => '/moderation', 'requires' => ['auth'], 'then' => []],
        'channels.manage' => ['path' => '/manage/channels', 'requires' => ['auth'], 'then' => []],
        'tags.manage' => ['path' => '/manage/tags', 'requires' => ['auth'], 'then' => []],
    ];

    /**
     * @return array<string, array{name: string, path: string, requires: list<string>, then: array<string, string>}>
     */
    public static function all(): array
    {
        $screens = [];

        foreach (array_keys(self::SCREENS) as $key) {
            $screens[$key] = [
                'name' => self::name($key),
                'path' => self::path($key),
                'requires' => self::requires($key),
                'then' => self::SCREENS[$key]['then'],
            ];
        }

        return $screens;
    }

    public static function prefix(?string $override = null): string
    {
        $raw = $override ?? self::configValue('forum.screens.prefix', self::DEFAULT_PATH_PREFIX);

        if (! is_string($raw)) {
            return self::DEFAULT_PATH_PREFIX;
        }

        self::assertSafePrefix($raw);

        $collapsed = preg_replace('#/+#', '/', trim($raw)) ?? '';
        $trimmed = trim($collapsed, '/');

        return $trimmed === '' ? '/' : '/'.$trimmed;
    }

    public static function name(string $key): string
    {
        self::screen($key);

        return self::PREFIX.$key;
    }

    public static function path(string $key, ?string $prefix = null): string
    {
        $suffix = self::screen($key)['path'];
        $base = self::prefix($prefix);

        if ($suffix === '') {
            return $base;
        }

        return $base === '/' ? $suffix : $base.$suffix;
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    public static function pathFor(string $key, array $parameters = [], ?string $prefix = null): string
    {
        $template = self::path($key, $prefix);

        return preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static fn (array $matches): string => self::substituteParameter($key, $matches[1], $parameters),
            $template,
        ) ?? $template;
    }

    /**
     * @return list<string>
     */
    public static function requires(string $key): array
    {
        return self::screen($key)['requires'];
    }

    public static function then(string $key, string $verb): ?string
    {
        return self::screen($key)['then'][$verb] ?? null;
    }

    public static function allowsGuest(string $key): bool
    {
        return self::isReadScreen($key) && (bool) self::configValue('forum.guest_access.allow_reading', true);
    }

    public static function requiresAuth(string $key): bool
    {
        return ! self::allowsGuest($key);
    }

    /**
     * @return array{path: string, requires: list<string>, then: array<string, string>}
     */
    private static function screen(string $key): array
    {
        return self::SCREENS[$key] ?? throw new InvalidArgumentException("Unknown screen [{$key}].");
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    private static function substituteParameter(string $key, string $name, array $parameters): string
    {
        $value = $parameters[$name] ?? null;
        $raw = $value === null ? '' : (string) $value;
        $trimmed = trim($raw);

        if (self::isInvalidParameter($raw, $trimmed)) {
            throw new InvalidArgumentException("Missing or invalid parameter [{$name}] for screen [{$key}].");
        }

        return rawurlencode($raw);
    }

    private static function assertSafePrefix(string $raw): void
    {
        if (self::isUnsafePrefix($raw)) {
            throw new InvalidArgumentException("Invalid forum screen prefix [{$raw}].");
        }
    }

    private static function isUnsafePrefix(string $raw): bool
    {
        return self::hasControlChars($raw) || str_contains($raw, ':') || strpbrk($raw, '?#\\') !== false || self::hasDotSegments($raw);
    }

    private static function isInvalidParameter(string $raw, string $trimmed): bool
    {
        return $trimmed === '' || self::hasControlChars($raw) || self::isDotSegment($trimmed);
    }

    private static function hasControlChars(string $value): bool
    {
        return preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
    }

    private static function hasDotSegments(string $raw): bool
    {
        foreach (explode('/', trim($raw)) as $segment) {
            if (self::isDotSegment($segment)) {
                return true;
            }
        }

        return false;
    }

    private static function isDotSegment(string $segment): bool
    {
        return $segment === '.' || $segment === '..';
    }

    private static function isReadScreen(string $key): bool
    {
        return self::screen($key)['requires'] === ['read'];
    }

    private static function configValue(string $key, mixed $default): mixed
    {
        $container = Container::getInstance();

        if (! $container->bound('config')) {
            return $default;
        }

        $config = $container->make('config');

        return $config instanceof Repository ? $config->get($key, $default) : $default;
    }
}
