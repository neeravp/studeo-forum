<?php

declare(strict_types=1);

use Studeo\Forum\Tests\Support\PackageInspector;
use Symfony\Component\Process\Process;

function createInspectorFixtureDir(): string
{
    $tempDir = sys_get_temp_dir().'/forum_pkg_inspector_'.bin2hex(random_bytes(8));
    mkdir($tempDir, 0777, true);
    mkdir($tempDir.'/Data', 0777, true);
    mkdir($tempDir.'/vendor/acme', 0777, true);
    mkdir($tempDir.'/.pest', 0777, true);

    file_put_contents($tempDir.'/composer.json', '{}');
    file_put_contents($tempDir.'/Data/SampleData.php', '<?php');
    file_put_contents($tempDir.'/vendor/acme/Autoload.php', '<?php');
    file_put_contents($tempDir.'/composer.lock', '{}');
    file_put_contents($tempDir.'/.DS_Store', '');
    file_put_contents($tempDir.'/.pest/cache.txt', '');

    return $tempDir;
}

function removeInspectorFixtureDir(string $directory): void
{
    if (! is_dir($directory)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($directory);
}

it('scans package files returning sorted relative paths and skipping generated entries', function (): void {
    $directory = createInspectorFixtureDir();

    try {
        expect(PackageInspector::scanFiles($directory))->toBe([
            'Data/SampleData.php',
            'composer.json',
        ]);
    } finally {
        removeInspectorFixtureDir($directory);
    }
});

it('falls back to scanning files when trackedFiles runs outside a git repository', function (): void {
    $directory = createInspectorFixtureDir();

    try {
        expect(PackageInspector::trackedFiles($directory))->toBe([
            'Data/SampleData.php',
            'composer.json',
        ]);
    } finally {
        removeInspectorFixtureDir($directory);
    }
});

it('uses git ls-files when a git repository is present', function (): void {
    $gitDirectory = sys_get_temp_dir().'/forum_git_inspector_'.bin2hex(random_bytes(8));
    mkdir($gitDirectory, 0777, true);
    file_put_contents($gitDirectory.'/Untracked.php', '<?php');

    try {
        $init = new Process(['git', 'init'], $gitDirectory);
        $init->setInput('');
        $init->mustRun();

        expect(PackageInspector::trackedFiles($gitDirectory))->toBeEmpty();
    } finally {
        removeInspectorFixtureDir($gitDirectory);
    }
});
