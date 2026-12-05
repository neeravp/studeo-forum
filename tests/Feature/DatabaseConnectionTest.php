<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Studeo\Forum\Tests\Support\TestDatabase;

it('runs against an allowed local test database matching the active driver', function (): void {
    $connection = DB::connection();
    $driver = $connection->getConfig('driver');
    $database = $connection->getConfig('database');
    $host = $connection->getConfig('host');

    expect($driver)->toBe(TestDatabase::driver())
        ->and($driver)->toBeIn(['pgsql', 'mysql'])
        ->and(is_string($database) && str_ends_with($database, '_test'))->toBeTrue()
        ->and($host)->toBeIn(['127.0.0.1', 'localhost', '::1']);

    $row = DB::selectOne('select 1 as ok');

    expect($row)->toBeObject();

    $values = is_object($row) ? get_object_vars($row) : [];

    expect((int) ($values['ok'] ?? 0))->toBe(1);
});
