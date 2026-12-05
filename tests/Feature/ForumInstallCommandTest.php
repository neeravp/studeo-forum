<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Illuminate\Testing\PendingCommand;
use SplFileInfo;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Support\InstalledPackages;
use Symfony\Component\Process\Process;

use function Pest\Laravel\artisan;

/**
 * @param  array<string, mixed>  $parameters
 */
function forumInstallCommand(array $parameters = []): PendingCommand
{
    $command = artisan('forum:install', $parameters);

    if (! $command instanceof PendingCommand) {
        throw new RuntimeException('Expected PendingCommand from artisan(forum:install).');
    }

    return $command;
}

function withIsolatedForumWorkspace(callable $callback): void
{
    $workspace = sys_get_temp_dir().'/forum-install-test-'.uniqid('', true);
    $originalBasePath = app()->basePath();
    $previousPublishes = ServiceProvider::$publishes;
    $previousPublishGroups = ServiceProvider::$publishGroups;

    File::deleteDirectory($workspace);
    File::makeDirectory($workspace, 0755, true);

    try {
        app()->setBasePath($workspace);
        Forum::flushState();
        ServiceProvider::$publishes = [];
        ServiceProvider::$publishGroups = [];
        (new ForumServiceProvider(app()))->boot();
        $callback($workspace);
    } finally {
        Forum::flushState();
        ServiceProvider::$publishes = $previousPublishes;
        ServiceProvider::$publishGroups = $previousPublishGroups;
        app()->setBasePath($originalBasePath);
        File::deleteDirectory($workspace);
    }
}

it('publishes configuration and migrations idempotently and respects --force', function (): void {
    $packagePath = dirname(__DIR__, 2);

    withIsolatedForumWorkspace(function (string $workspace) use ($packagePath): void {
        forumInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
            ->expectsOutputToContain('No frontend package selected (headless mode).')
            ->assertSuccessful();

        $configPath = "{$workspace}/config/forum.php";
        $migrations = File::files("{$workspace}/database/migrations");

        expect(File::exists($configPath))->toBeTrue()
            ->and($migrations)->toHaveCount(13);

        $pint = new Process([
            PHP_BINARY,
            "{$packagePath}/vendor/bin/pint",
            '--test',
            $configPath,
            "{$workspace}/database/migrations",
        ], $packagePath);
        $pint->setInput('');
        $pint->run();

        expect($pint->isSuccessful())->toBeTrue($pint->getOutput().$pint->getErrorOutput());

        File::put($configPath, "<?php\n\nreturn ['custom' => true];\n");

        forumInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
            ->expectsOutputToContain('Forum configuration already exists; skipped.')
            ->expectsOutputToContain('Forum migrations already exist; skipped.')
            ->assertSuccessful();

        expect(File::get($configPath))->toBe("<?php\n\nreturn ['custom' => true];\n");

        forumInstallCommand(['--frontend' => 'none', '--force' => true, '--no-interaction' => true])
            ->assertSuccessful();

        expect(File::get($configPath))->toContain("'table_prefix' => 'forum_'");
    });
});

it('prints next steps for livewire, inertia, installed packages, and optional --abilities', function (): void {
    withIsolatedForumWorkspace(function (string $workspace): void {
        forumInstallCommand(['--frontend' => 'livewire', '--abilities' => true, '--no-interaction' => true])
            ->expectsOutputToContain('composer require studeo/forum-livewire')
            ->expectsOutputToContain('php artisan forum-livewire:install')
            ->assertSuccessful();

        expect(File::exists("{$workspace}/app/Models/CustomForumAbility.php"))->toBeTrue()
            ->and(File::glob("{$workspace}/database/migrations/*_create_forum_custom_abilities_table.php"))->toHaveCount(1);

        forumInstallCommand(['--frontend' => 'inertia', '--no-interaction' => true])
            ->expectsOutputToContain('composer require studeo/forum-inertia-vue')
            ->expectsOutputToContain('php artisan forum-inertia-vue:install')
            ->assertSuccessful();

        app()->instance(InstalledPackages::class, new InstalledPackages(['studeo/forum-livewire']));

        forumInstallCommand(['--frontend' => 'livewire', '--no-interaction' => true])
            ->expectsOutputToContain('studeo/forum-livewire is already installed. Run: php artisan forum-livewire:install')
            ->assertSuccessful();
    });
});

it('refuses to run in production or with an unknown --frontend value without writing files', function (): void {
    withIsolatedForumWorkspace(function (string $workspace): void {
        forumInstallCommand(['--frontend' => 'react', '--no-interaction' => true])
            ->expectsOutputToContain('Unknown frontend [react]. Example: php artisan forum:install --frontend=livewire')
            ->assertFailed();

        expect(File::exists("{$workspace}/config/forum.php"))->toBeFalse()
            ->and(File::exists("{$workspace}/database/migrations"))->toBeFalse();

        $originalEnv = app()['env'];
        app()['env'] = 'production';

        try {
            forumInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
                ->expectsOutputToContain('production')
                ->assertFailed();
        } finally {
            app()['env'] = $originalEnv;
        }

        expect(File::exists("{$workspace}/config/forum.php"))->toBeFalse();
    });
});

it('completes without blocking when run in a fresh process with closed stdin', function (): void {
    $packagePath = dirname(__DIR__, 2);

    withIsolatedForumWorkspace(function (string $workspace) use ($packagePath): void {
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = \Orchestra\Testbench\Foundation\Application::make()->createApplication();
$app->setBasePath($argv[1]);
$app->register(\Studeo\Forum\ForumServiceProvider::class);
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$status = $kernel->call('forum:install');
echo $status.':'.trim($kernel->output());
exit($status);
PHP;

        $process = new Process([PHP_BINARY, '-r', $script, $workspace], $packagePath);
        $process->setInput('');
        $process->setTimeout(15);
        $process->run();

        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput())
            ->and($process->getOutput())->toContain('No frontend package selected (headless mode).')
            ->and(File::exists("{$workspace}/config/forum.php"))->toBeTrue();
    });
});

it('publishes migrations with canonical filenames that deduplicate against package migrations', function (): void {
    $packageMigrations = dirname(__DIR__, 2).'/database/migrations';

    withIsolatedForumWorkspace(function (string $workspace) use ($packageMigrations): void {
        forumInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
            ->assertSuccessful();

        $publishedNames = array_map(
            static fn (SplFileInfo $file): string => $file->getFilename(),
            File::files("{$workspace}/database/migrations"),
        );
        $packageNames = array_map(
            static fn (SplFileInfo $file): string => $file->getFilename(),
            File::files($packageMigrations),
        );
        sort($publishedNames);
        sort($packageNames);

        expect($publishedNames)->toBe($packageNames);

        $migrator = app('migrator');
        $allFiles = $migrator->getMigrationFiles([
            ...$migrator->paths(),
            "{$workspace}/database/migrations",
        ]);
        $forumFiles = array_filter(
            $allFiles,
            static fn (string $key): bool => str_contains($key, '_create_forum_'),
            ARRAY_FILTER_USE_KEY,
        );

        expect($forumFiles)->toHaveCount(13);

        foreach ($forumFiles as $file) {
            expect($file)->toStartWith("{$workspace}/database/migrations/");
        }

        forumInstallCommand(['--frontend' => 'none', '--force' => true, '--no-interaction' => true])
            ->assertSuccessful();

        expect(File::files("{$workspace}/database/migrations"))->toHaveCount(13);
    });
});
