<?php

declare(strict_types=1);

use Studeo\Forum\Tests\Support\TestDatabase;

/**
 * @param  array<string, ?string>  $overrides
 */
function withTestDatabaseEnv(array $overrides, callable $callback): mixed
{
    $keys = ['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
    $previous = [];

    foreach ($keys as $key) {
        $previous[$key] = getenv($key);
    }

    foreach ($overrides as $key => $value) {
        if ($value === null) {
            putenv($key);
        } else {
            putenv("{$key}={$value}");
        }
    }

    try {
        return $callback();
    } finally {
        foreach ($previous as $key => $value) {
            if ($value === false) {
                putenv($key);
            } else {
                putenv("{$key}={$value}");
            }
        }
    }
}

it('refuses non-local database hosts', function (string $host): void {
    expect(fn () => TestDatabase::assertSafe($host, 'forum_test'))
        ->toThrow(RuntimeException::class, 'localhost');
})->with([
    'remote ipv4' => ['10.0.0.5'],
    'production hostname' => ['db.example.com'],
    'wildcard bind' => ['0.0.0.0'],
]);

it('refuses database names that do not end with _test', function (string $database): void {
    expect(fn () => TestDatabase::assertSafe('127.0.0.1', $database))
        ->toThrow(RuntimeException::class, '_test');
})->with([
    'bare name' => ['forum'],
    'production name' => ['forum_production'],
    'suffix substring only' => ['forum_testing'],
    'empty name' => [''],
]);

it('accepts local hosts paired with a _test database name', function (string $host): void {
    TestDatabase::assertSafe($host, 'forum_test');

    expect(true)->toBeTrue();
})->with([
    'ipv4 loopback' => ['127.0.0.1'],
    'localhost hostname' => ['localhost'],
    'ipv6 loopback' => ['::1'],
]);

it('builds pgsql and mysql connection arrays from env and refuses sqlite', function (): void {
    $pgsql = withTestDatabaseEnv([
        'DB_CONNECTION' => 'pgsql',
        'DB_HOST' => 'localhost',
        'DB_PORT' => '5433',
        'DB_DATABASE' => 'forum_custom_test',
        'DB_USERNAME' => 'forum_pg',
        'DB_PASSWORD' => 'secret',
    ], static fn (): array => TestDatabase::connection());

    expect($pgsql['driver'])->toBe('pgsql')
        ->and($pgsql['host'])->toBe('localhost')
        ->and($pgsql['port'])->toBe(5433)
        ->and($pgsql['database'])->toBe('forum_custom_test')
        ->and($pgsql['username'])->toBe('forum_pg')
        ->and($pgsql['password'])->toBe('secret');

    $mysqlDefaults = withTestDatabaseEnv([
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => null,
        'DB_PORT' => null,
        'DB_DATABASE' => null,
        'DB_USERNAME' => null,
        'DB_PASSWORD' => null,
    ], static fn (): array => TestDatabase::connection());

    expect($mysqlDefaults['driver'])->toBe('mysql')
        ->and($mysqlDefaults['host'])->toBe('127.0.0.1')
        ->and($mysqlDefaults['port'])->toBe(3306)
        ->and($mysqlDefaults['database'])->toBe('forum_test')
        ->and($mysqlDefaults['username'])->toBe('root')
        ->and($mysqlDefaults['password'])->toBe('');

    expect(fn () => withTestDatabaseEnv(
        ['DB_CONNECTION' => 'sqlite'],
        static fn (): string => TestDatabase::driver(),
    ))->toThrow(RuntimeException::class, 'pgsql or mysql');
});
