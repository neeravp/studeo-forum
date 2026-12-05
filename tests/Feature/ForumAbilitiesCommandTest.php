<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Studeo\Forum\Tests\Support\TestDatabase;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Process\Process;

it('generates the documented custom ability files through the real command', function (): void {
    $packagePath = dirname(__DIR__, 2);
    $workspace = sys_get_temp_dir().'/forum-abilities-test-'.uniqid('', true);
    $originalBasePath = app()->basePath();

    File::deleteDirectory($workspace);
    File::makeDirectory($workspace, 0755, true);

    try {
        app()->setBasePath($workspace);

        expect(Artisan::call('forum:abilities', ['--no-interaction' => true]))->toBe(0);

        $migration = collect(File::files($workspace.'/database/migrations'))->first();

        if (! $migration instanceof SplFileInfo) {
            throw new RuntimeException('Expected generated migration file.');
        }

        $modelPath = $workspace.'/app/Models/CustomForumAbility.php';
        $migrationContents = File::get($migration->getPathname());
        $modelContents = File::get($modelPath);

        expect(File::exists($modelPath))->toBeTrue()
            ->and(File::files($workspace.'/database/migrations'))->toHaveCount(1)
            ->and($modelContents)->toContain('namespace App\Models;')
            ->and($modelContents)->toContain('use Studeo\Forum\Support\Tables;')
            ->and($modelContents)->toContain("return Tables::name('custom_abilities');")
            ->and($modelContents)->toContain('CustomForumAbilityService')
            ->and($modelContents)->toContain('validatedAttributes')
            ->and($modelContents)->toContain('use LogicException;')
            ->and($modelContents)->toContain("isDirty('key')")
            ->and($modelContents)->not->toMatch('/TODO|placeholder|{{|}}/i')
            ->and($migrationContents)->toContain('use Studeo\Forum\Support\Tables;')
            ->and($migrationContents)->toContain("\$tableName = Tables::name('custom_abilities');")
            ->and($migrationContents)->toContain('Schema::create($tableName')
            ->and($migrationContents)->toContain('$grammar->wrapTable($tableName)')
            ->and($migrationContents)->toContain("\$grammar->wrap('key')")
            ->and($migrationContents)->toContain("Tables::indexName('custom_abilities', ['key', 'namespace'], 'check')")
            ->and($migrationContents)->toContain('match ($connection->getDriverName())')
            ->and($migrationContents)->toContain("'mysql', 'mariadb'")
            ->and($migrationContents)->toContain("convert({\$column} using utf8mb4) collate utf8mb4_bin like 'app.forum._%'")
            ->and($migrationContents)->toContain("{\$column} like 'app.forum._%'")
            ->and($migrationContents)->toContain('$connection->statement(')
            ->and($migrationContents)->toContain("Schema::dropIfExists(Tables::name('custom_abilities'))")
            ->and($migrationContents)->not->toContain('->collation(')
            ->and($migrationContents)->not->toContain('use Illuminate\Support\Facades\DB;')
            ->and($migrationContents)->not->toContain('"key"')
            ->and($migrationContents)->not->toContain('drop constraint');

        $pint = new Process([
            PHP_BINARY,
            "{$packagePath}/vendor/bin/pint",
            '--test',
            $migration->getPathname(),
            $modelPath,
        ], $packagePath);
        $pint->setInput('');
        $pint->run();

        expect($pint->isSuccessful())->toBeTrue($pint->getOutput().$pint->getErrorOutput());

        expect(Artisan::call('forum:abilities', ['--no-interaction' => true]))->toBe(0)
            ->and(File::get($modelPath))->toBe($modelContents)
            ->and(File::get($migration->getPathname()))->toBe($migrationContents);

        File::put($modelPath, "<?php\n");

        expect(Artisan::call('forum:abilities', ['--no-interaction' => true]))->not->toBe(0)
            ->and(File::get($modelPath))->toBe("<?php\n");

        expect(Artisan::call('forum:abilities', ['--force' => true, '--no-interaction' => true]))->toBe(0)
            ->and(File::get($modelPath))->toBe($modelContents);

        $connection = TestDatabase::connection();
        $probeEnvironment = array_filter([
            ...$_ENV,
            ...$_SERVER,
            'DB_CONNECTION' => TestDatabase::driver(),
            'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'],
            'DB_PASSWORD' => $connection['password'],
        ], static fn (mixed $value): bool => is_string($value));

        $probeScript = <<<'PHP'
require 'vendor/autoload.php';
require $argv[2];

$app = \Orchestra\Testbench\Foundation\Application::make()->createApplication();
\Illuminate\Support\Facades\Facade::setFacadeApplication($app);

$connection = \Studeo\Forum\Tests\Support\TestDatabase::connection();
\Studeo\Forum\Tests\Support\TestDatabase::assertSafe($connection['host'], $connection['database']);
$driver = \Studeo\Forum\Tests\Support\TestDatabase::driver();
$app['config']->set('database.default', $driver);
$app['config']->set('database.connections.'.$driver, $connection);
$app->register(\Studeo\Forum\ForumServiceProvider::class);
$app['config']->set('forum.table_prefix', 'forum_');
$app['config']->set('forum.tables.custom_abilities', 'cmd_probe');

$class = 'App\\Models\\CustomForumAbility';
if (! class_exists($class) || ! is_subclass_of($class, \Illuminate\Database\Eloquent\Model::class)) {
    fwrite(STDERR, "Invalid generated model class\n");
    exit(1);
}

$modelInstance = new $class();
if ($modelInstance->getTable() !== 'forum_cmd_probe') {
    fwrite(STDERR, "Expected CustomForumAbility::getTable() to resolve forum_cmd_probe\n");
    exit(1);
}

$migration = require $argv[1];
if (! $migration instanceof \Illuminate\Database\Migrations\Migration) {
    fwrite(STDERR, "Expected migration instance\n");
    exit(1);
}

$up = [$migration, 'up'];
$down = [$migration, 'down'];
if (! is_callable($up) || ! is_callable($down)) {
    fwrite(STDERR, "Expected callable up and down\n");
    exit(1);
}

\Illuminate\Support\Facades\Schema::dropIfExists('forum_cmd_probe');
$up();

try {
    if (! \Illuminate\Support\Facades\Schema::hasTable('forum_cmd_probe')) {
        fwrite(STDERR, "Missing probe table after up()\n");
        exit(1);
    }

    foreach (['forum.invalid', 'App.forum.valid', 'app.forum.'] as $invalidKey) {
        $constraintRejected = false;
        try {
            \Illuminate\Support\Facades\DB::table('forum_cmd_probe')->insert([
                'key' => $invalidKey,
                'label' => 'Invalid key',
                'description' => null,
                'enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException) {
            $constraintRejected = true;
        }

        if (! $constraintRejected) {
            fwrite(STDERR, "Invalid namespace key [{$invalidKey}] was not rejected by database constraint\n");
            exit(1);
        }
    }

    \Illuminate\Support\Facades\DB::table('forum_cmd_probe')->insert([
        'key' => 'app.forum.valid',
        'label' => 'Valid ability',
        'description' => null,
        'enabled' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if (! \Illuminate\Support\Facades\DB::table('forum_cmd_probe')->where('key', 'app.forum.valid')->exists()) {
        fwrite(STDERR, "Valid ability row missing\n");
        exit(1);
    }
} finally {
    $down();
}

if (\Illuminate\Support\Facades\Schema::hasTable('forum_cmd_probe')) {
    fwrite(STDERR, "Probe table still exists after down()\n");
    exit(1);
}

echo 'verified';
PHP;

        $process = new Process([
            PHP_BINARY,
            '-r',
            $probeScript,
            $migration->getPathname(),
            $modelPath,
        ], $packagePath, $probeEnvironment);
        $process->setInput('');
        $process->run();

        expect($process->getErrorOutput())->toBe('')
            ->and($process->isSuccessful())->toBeTrue()
            ->and($process->getOutput())->toBe('verified');
    } finally {
        app()->setBasePath($originalBasePath);
        File::deleteDirectory($workspace);
    }
});
