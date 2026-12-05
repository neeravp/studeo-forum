<?php

declare(strict_types=1);

namespace Studeo\Forum\Tests\Support;

use RuntimeException;

final class TestDatabase
{
    private const array ALLOWED_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    public static function assertSafe(string $host, string $database): void
    {
        if (! self::isAllowedHost($host)) {
            throw new RuntimeException("Unsafe database host [{$host}]: tests may only run against localhost");
        }

        if (! self::isTestDatabase($database)) {
            throw new RuntimeException("Unsafe database name [{$database}]: test database name must end in _test");
        }
    }

    /**
     * The driver the suite runs on, from the configuration: pgsql (the default) or mysql.
     */
    public static function driver(): string
    {
        $driver = self::nonEmptyEnv('DB_CONNECTION', 'pgsql');

        if (! in_array($driver, ['pgsql', 'mysql'], true)) {
            throw new RuntimeException("Unsupported test database driver [{$driver}]: use pgsql or mysql");
        }

        return $driver;
    }

    /**
     * @return array{
     *     driver: string,
     *     host: string,
     *     port: int,
     *     database: string,
     *     username: string,
     *     password: string,
     *     charset: string,
     *     prefix: string,
     *     collation?: string,
     *     strict?: bool,
     *     engine?: null,
     *     prefix_indexes?: bool,
     *     search_path?: string,
     *     sslmode?: string
     * }
     */
    public static function connection(): array
    {
        if (self::driver() === 'mysql') {
            return self::mysqlConnection();
        }

        return self::pgsqlConnection();
    }

    /**
     * @return array{
     *     driver: string,
     *     host: string,
     *     port: int,
     *     database: string,
     *     username: string,
     *     password: string,
     *     charset: string,
     *     collation: string,
     *     prefix: string,
     *     strict: bool,
     *     engine: null
     * }
     */
    private static function mysqlConnection(): array
    {
        return [
            'driver' => 'mysql',
            'host' => self::nonEmptyEnv('DB_HOST', '127.0.0.1'),
            'port' => (int) self::nonEmptyEnv('DB_PORT', '3306'),
            'database' => self::nonEmptyEnv('DB_DATABASE', 'forum_test'),
            'username' => self::nonEmptyEnv('DB_USERNAME', 'root'),
            'password' => self::rawEnv('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_0900_ai_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ];
    }

    /**
     * @return array{
     *     driver: string,
     *     host: string,
     *     port: int,
     *     database: string,
     *     username: string,
     *     password: string,
     *     charset: string,
     *     prefix: string,
     *     prefix_indexes: bool,
     *     search_path: string,
     *     sslmode: string
     * }
     */
    private static function pgsqlConnection(): array
    {
        return [
            'driver' => 'pgsql',
            'host' => self::nonEmptyEnv('DB_HOST', '127.0.0.1'),
            'port' => (int) self::nonEmptyEnv('DB_PORT', '5432'),
            'database' => self::nonEmptyEnv('DB_DATABASE', 'forum_test'),
            'username' => self::nonEmptyEnv('DB_USERNAME', 'postgres'),
            'password' => self::rawEnv('DB_PASSWORD', 'postgres'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ];
    }

    private static function nonEmptyEnv(string $key, string $default): string
    {
        $value = getenv($key);

        if ($value === false) {
            return $default;
        }

        if ($value === '') {
            return $default;
        }

        return $value;
    }

    private static function rawEnv(string $key, string $default): string
    {
        $value = getenv($key);

        if ($value === false) {
            return $default;
        }

        return $value;
    }

    private static function isAllowedHost(string $host): bool
    {
        return in_array($host, self::ALLOWED_HOSTS, true);
    }

    private static function isTestDatabase(string $database): bool
    {
        return str_ends_with($database, '_test');
    }
}
