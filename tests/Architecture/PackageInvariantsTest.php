<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Forum\Actions\AwardForumReputationPointsAction;
use Studeo\Forum\Actions\PruneOrphanedForumImagesAction;
use Studeo\Forum\Actions\RecordForumThreadViewAction;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Support\InputData;
use Studeo\Forum\Support\OutputData;
use Studeo\Forum\Support\PublicAction;
use Studeo\Forum\Tests\Support\PackageInspector;

it('keeps the package namespace flat and independent of host application code', function (): void {
    $root = PackageInspector::packageRoot();
    $composer = json_decode((string) file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);
    $namespace = array_key_first($composer['autoload']['psr-4'] ?? []);
    $files = PackageInspector::sourceFiles(
        ['Actions', 'Console', 'Contracts', 'Data', 'Enums', 'Events', 'Exceptions', 'Http', 'Models', 'Queries', 'Rules', 'Services', 'Support'],
        ['ForumServiceProvider.php', 'Forum.php', 'Screens.php'],
    );

    $violations = [];

    foreach ($files as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $references = PackageInspector::referencedClassNames($content);
        $hostImports = array_values(array_filter(
            $references,
            static fn (string $reference): bool => str_starts_with($reference, 'App\\')
                || $reference === 'Illuminate\\Foundation\\Auth\\User',
        ));

        if (! is_string($namespace)) {
            $violations[] = "{$file} has no package namespace";
        } elseif (preg_match('/^namespace\s+([^;]+);/m', $content, $match) !== 1) {
            $violations[] = "{$file} has no namespace";
        } elseif (! str_starts_with(trim($match[1]), rtrim($namespace, '\\'))) {
            $violations[] = "{$file} escapes the package namespace";
        }

        if ($hostImports !== []) {
            $violations[] = "{$file} imports forbidden host identity types: ".implode(', ', $hostImports);
        }
    }

    expect($violations)->toBeEmpty();
});

it('enforces package layering and forbids presentation, HTTP and implicit auth imports', function (): void {
    $root = PackageInspector::packageRoot();
    $allowedPackageLayers = [
        'Enums' => ['Enums'],
        'Events' => ['Events', 'Enums'],
        'Exceptions' => ['Exceptions', 'Enums'],
        'Rules' => ['Rules', 'Enums'],
        'Contracts' => ['Contracts', 'Enums', 'Data'],
        'Support' => ['Support', 'Contracts', 'Enums'],
        'Data' => ['Data', 'Support', 'Enums', 'Models', 'Contracts'],
        'Models' => ['Models', 'Contracts', 'Enums', 'Support', 'Database'],
        'Queries' => ['Queries', 'Models', 'Data', 'Enums', 'Support', 'Contracts', 'Screens'],
        'Services' => ['Services', 'Contracts', 'Enums', 'Models', 'Data', 'Support', 'Exceptions', 'Rules', 'Screens'],
        'Actions' => ['Actions', 'Contracts', 'Data', 'Enums', 'Events', 'Exceptions', 'Models', 'Rules', 'Services', 'Support'],
        'Console' => ['Console', 'Contracts', 'Data', 'Enums', 'Models', 'Services', 'Support'],
        'Http' => ['Http', 'Actions', 'Contracts', 'Data', 'Enums', 'Exceptions', 'Models', 'Queries', 'Rules', 'Services', 'Support'],
    ];

    $alwaysForbiddenPrefixes = [
        'Livewire\\',
        'Inertia\\',
        'Illuminate\\View\\',
        'Illuminate\\Support\\Facades\\View',
        'Illuminate\\Support\\Facades\\Blade',
        'Illuminate\\Support\\Facades\\Auth',
        'Illuminate\\Support\\Facades\\Gate',
    ];

    $domainForbiddenPrefixes = [
        'Illuminate\\Http\\',
        'Illuminate\\Routing\\',
        'Illuminate\\Support\\Facades\\Route',
    ];

    $files = PackageInspector::sourceFiles(
        array_keys($allowedPackageLayers),
        ['ForumServiceProvider.php', 'Forum.php', 'Screens.php'],
    );

    $violations = [];

    foreach ($files as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $references = PackageInspector::referencedClassNames($content);
        $layer = explode('/', $file)[0];
        $isDomainLayer = ! in_array($layer, ['Http', 'ForumServiceProvider.php'], true);
        $forbiddenPrefixes = $isDomainLayer
            ? [...$alwaysForbiddenPrefixes, ...$domainForbiddenPrefixes]
            : $alwaysForbiddenPrefixes;

        foreach ($references as $reference) {
            foreach ($forbiddenPrefixes as $prefix) {
                if (str_starts_with($reference, $prefix)) {
                    $violations[] = "{$file} references forbidden namespace {$reference}";
                }
            }

            if (isset($allowedPackageLayers[$layer]) && str_starts_with($reference, 'Studeo\\Forum\\')) {
                $targetLayer = explode('\\', substr($reference, strlen('Studeo\\Forum\\')))[0];
                if (! in_array($targetLayer, $allowedPackageLayers[$layer], true)) {
                    $violations[] = "{$file} ({$layer}) must not depend on {$reference} ({$targetLayer})";
                }
            }
        }
    }

    expect($violations)->toBeEmpty();
});

it('declares concrete classes outside Models as final and Data and Events classes as readonly', function (): void {
    $root = PackageInspector::packageRoot();
    $files = PackageInspector::sourceFiles(
        ['Actions', 'Console', 'Contracts', 'Data', 'Enums', 'Events', 'Exceptions', 'Http', 'Queries', 'Rules', 'Services', 'Support'],
        ['ForumServiceProvider.php', 'Forum.php', 'Screens.php'],
    );

    $violations = [];

    foreach ($files as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $className = PackageInspector::classNameFromSource($content);

        if ($className === null || ! class_exists($className)) {
            continue;
        }

        $reflection = new ReflectionClass($className);
        if ($reflection->isAbstract()) {
            continue;
        }

        if (! $reflection->isFinal()) {
            $violations[] = "{$className} in {$file} must be final";
        }

        if ((str_starts_with($file, 'Data/') || str_starts_with($file, 'Events/')) && ! $reflection->isReadOnly()) {
            $violations[] = "{$className} in {$file} must be readonly";
        }
    }

    expect($violations)->toBeEmpty();
});

it('forbids raw static I/O calls and infrastructure facades in domain layers', function (): void {
    $root = PackageInspector::packageRoot();
    $forbiddenFunctions = [
        'file',
        'file_exists',
        'file_get_contents',
        'file_put_contents',
        'fopen',
        'fwrite',
        'fread',
        'unlink',
        'rmdir',
        'mkdir',
        'rename',
        'copy',
        'chmod',
        'glob',
        'scandir',
        'is_file',
        'is_dir',
        'curl_init',
        'curl_exec',
        'fsockopen',
        'exec',
        'shell_exec',
        'system',
        'passthru',
        'proc_open',
        'popen',
        'env',
        'getenv',
        'putenv',
        'dd',
        'dump',
        'var_dump',
        'print_r',
        'die',
        'exit',
        'echo',
        'print',
    ];

    $forbiddenIoFacades = [
        'Illuminate\\Support\\Facades\\File',
        'Illuminate\\Support\\Facades\\Storage',
        'Illuminate\\Support\\Facades\\Http',
        'Illuminate\\Support\\Facades\\Process',
    ];

    $forbiddenDomainFacades = [
        'Illuminate\\Support\\Facades\\DB',
        'Illuminate\\Support\\Facades\\Schema',
        'Illuminate\\Support\\Facades\\Cache',
        'Illuminate\\Support\\Facades\\Mail',
        'Illuminate\\Support\\Facades\\Notification',
        'Illuminate\\Support\\Facades\\Queue',
        'Illuminate\\Support\\Facades\\Bus',
    ];

    $pureLayers = ['Contracts', 'Data', 'Enums', 'Events', 'Exceptions', 'Models', 'Rules', 'Support', 'Forum.php', 'Screens.php'];
    $files = PackageInspector::sourceFiles(
        ['Actions', 'Console', 'Contracts', 'Data', 'Enums', 'Events', 'Exceptions', 'Http', 'Models', 'Queries', 'Rules', 'Services', 'Support'],
        ['ForumServiceProvider.php', 'Forum.php', 'Screens.php'],
    );

    $violations = [];

    foreach ($files as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $calls = PackageInspector::standaloneFunctionCalls($content);
        $references = PackageInspector::referencedClassNames($content);
        $layer = explode('/', $file)[0];

        foreach (array_intersect($calls, $forbiddenFunctions) as $call) {
            $violations[] = "{$file} calls forbidden raw I/O or global helper {$call}()";
        }

        foreach (array_intersect($references, $forbiddenIoFacades) as $facade) {
            $violations[] = "{$file} uses static I/O facade {$facade}";
        }

        if (in_array($layer, $pureLayers, true)) {
            foreach (array_intersect($references, $forbiddenDomainFacades) as $facade) {
                $violations[] = "{$file} ({$layer}) uses forbidden infrastructure facade {$facade}";
            }
        }
    }

    expect($violations)->toBeEmpty();
});

it('maintains tracked-file hygiene with strict top-level allowlists', function (): void {
    $root = PackageInspector::packageRoot();
    $tracked = PackageInspector::trackedFiles($root);

    $allowedRootFiles = [
        '.gitignore',
        'API.md',
        'CHANGELOG.md',
        'CONTRIBUTING.md',
        'DESIGN.md',
        'Forum.php',
        'ForumServiceProvider.php',
        'LICENSE',
        'README.md',
        'SECURITY.md',
        'SPEC.md',
        'Screens.php',
        'check.php',
        'composer.json',
        'phpstan.neon.dist',
        'phpunit.mysql.xml.dist',
        'phpunit.xml.dist',
    ];

    $allowedRootDirs = [
        '.github',
        'Actions',
        'Console',
        'Contracts',
        'Data',
        'Enums',
        'Events',
        'Exceptions',
        'Http',
        'Models',
        'Queries',
        'Rules',
        'Services',
        'Support',
        'config',
        'database',
        'resources',
        'routes',
        'tests',
    ];

    $forbiddenNames = ['.DS_Store', 'composer.lock', '.env'];
    $forbiddenExtensions = ['.log', '.sqlite', '.sqlite3', '.cache'];
    $violations = [];

    expect($tracked)->not->toBeEmpty();

    foreach ($tracked as $path) {
        $parts = explode('/', $path);
        $topLevel = $parts[0];
        $baseName = basename($path);

        if (count($parts) === 1) {
            if (! in_array($topLevel, $allowedRootFiles, true)) {
                $violations[] = "Unexpected tracked root file: {$path}";
            }
        } elseif (! in_array($topLevel, $allowedRootDirs, true)) {
            $violations[] = "Unexpected tracked top-level directory: {$path}";
        }

        if (in_array($baseName, $forbiddenNames, true)) {
            $violations[] = "Forbidden tracked artifact: {$path}";
        }

        foreach ($forbiddenExtensions as $extension) {
            if (str_ends_with($baseName, $extension)) {
                $violations[] = "Forbidden tracked file extension: {$path}";
            }
        }
    }

    $gitignoreLines = array_values(array_filter(
        array_map(trim(...), file("{$root}/.gitignore", FILE_IGNORE_NEW_LINES) ?: []),
        static fn (string $line): bool => $line !== '',
    ));

    expect($violations)->toBeEmpty()
        ->and($gitignoreLines)->toContain('/vendor', 'composer.lock', '.phpunit.result.cache', '.pest/', '.DS_Store');
});

it('contains no frontend packages, leftover module directories or frontend assets in core', function (): void {
    $root = PackageInspector::packageRoot();
    $composer = json_decode((string) file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);
    $tracked = PackageInspector::trackedFiles($root);

    $forbiddenDirs = [
        'Commands',
        'Controllers',
        'Policies',
        'Providers',
        'resources/css',
        'resources/js',
        'resources/views',
        'Livewire',
    ];

    $forbiddenExtensions = ['.blade.php', '.vue', '.jsx', '.tsx', '.ts', '.js', '.mjs', '.cjs', '.css', '.scss', '.sass', '.less'];
    $forbiddenAssetNames = ['package.json', 'package-lock.json', 'pnpm-lock.yaml', 'yarn.lock'];
    $forbiddenAssetPrefixes = ['vite.config.', 'tailwind.config.', 'postcss.config.'];
    $forbiddenPackages = ['livewire/livewire', 'inertiajs/inertia-laravel', 'studeo/forum-livewire', 'studeo/forum-inertia-vue'];

    $violations = [];

    foreach ($forbiddenDirs as $directory) {
        if (file_exists("{$root}/{$directory}")) {
            $violations[] = "Leftover directory or path exists on disk: {$directory}";
        }
    }

    foreach ($tracked as $path) {
        $baseName = basename($path);

        foreach ($forbiddenExtensions as $extension) {
            if (str_ends_with($baseName, $extension)) {
                $violations[] = "Forbidden frontend file in core: {$path}";
            }
        }

        if (in_array($baseName, $forbiddenAssetNames, true)) {
            $violations[] = "Forbidden frontend manifest in core: {$path}";
        }

        foreach ($forbiddenAssetPrefixes as $prefix) {
            if (str_starts_with($baseName, $prefix)) {
                $violations[] = "Forbidden frontend build config in core: {$path}";
            }
        }
    }

    $dependencies = array_merge(
        array_keys($composer['require'] ?? []),
        array_keys($composer['require-dev'] ?? []),
    );

    foreach (array_intersect($dependencies, $forbiddenPackages) as $package) {
        $violations[] = "Forbidden frontend package dependency in core: {$package}";
    }

    expect($violations)->toBeEmpty();
});

it('requires every action to either enforce host authorization or declare PublicAction', function (): void {
    $root = PackageInspector::packageRoot();
    $actionFiles = PackageInspector::sourceFiles(['Actions']);
    $publicActions = [];
    $violations = [];

    foreach ($actionFiles as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $className = PackageInspector::classNameFromSource($content);

        if ($className === null || ! class_exists($className)) {
            $violations[] = "{$file} does not declare a loadable class";

            continue;
        }

        $reflection = new ReflectionClass($className);
        $isPublicAction = $reflection->getAttributes(PublicAction::class) !== [];
        $constructor = $reflection->getConstructor();
        $hasAuthorizerParam = false;

        if ($constructor !== null) {
            foreach ($constructor->getParameters() as $parameter) {
                $type = $parameter->getType();
                if ($type instanceof ReflectionNamedType && $type->getName() === ForumAuthorizer::class) {
                    $hasAuthorizerParam = true;
                }
            }
        }

        $callsAllows = PackageInspector::containsMethodCall($content, 'allows');
        $references = PackageInspector::referencedClassNames($content);

        if ($isPublicAction) {
            $publicActions[] = $className;

            if ($hasAuthorizerParam || $callsAllows) {
                $violations[] = "{$className} is marked #[PublicAction] but performs authorization";
            }

            continue;
        }

        if (! $hasAuthorizerParam) {
            $violations[] = "{$className} must inject ForumAuthorizer";
        }

        if (! $callsAllows) {
            $violations[] = "{$className} must invoke \$authorizer->allows(...)";
        }

        foreach ([ForumAuthorizationContext::class, ForumAbility::class, AuthorizationException::class] as $requiredType) {
            if (! in_array($requiredType, $references, true)) {
                $violations[] = "{$className} must reference {$requiredType}";
            }
        }
    }

    sort($publicActions);

    expect($violations)->toBeEmpty()
        ->and($publicActions)->toBe([
            AwardForumReputationPointsAction::class,
            PruneOrphanedForumImagesAction::class,
            RecordForumThreadViewAction::class,
        ]);
});

it('splits Data classes into *Input extending InputData and *Data extending OutputData', function (): void {
    $root = PackageInspector::packageRoot();
    $dataFiles = PackageInspector::sourceFiles(['Data']);
    $violations = [];

    expect(class_exists(InputData::class))->toBeTrue()
        ->and(class_exists(OutputData::class))->toBeTrue()
        ->and(class_exists('Studeo\\Forum\\Support\\DataObject'))->toBeFalse();

    $inputBase = new ReflectionClass(InputData::class);
    $outputBase = new ReflectionClass(OutputData::class);

    expect($inputBase->isAbstract())->toBeTrue()
        ->and($inputBase->isReadOnly())->toBeTrue()
        ->and($outputBase->isAbstract())->toBeTrue()
        ->and($outputBase->isReadOnly())->toBeTrue()
        ->and($dataFiles)->not->toBeEmpty();

    foreach ($dataFiles as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $className = PackageInspector::classNameFromSource($content);

        if ($className === null || ! class_exists($className)) {
            $violations[] = "{$file} does not declare a loadable class";

            continue;
        }

        $reflection = new ReflectionClass($className);
        $shortName = $reflection->getShortName();

        if (! $reflection->isFinal() || ! $reflection->isReadOnly()) {
            $violations[] = "{$className} must be final readonly";
        }

        if (str_ends_with($shortName, 'Input')) {
            if (! $reflection->isSubclassOf(InputData::class)) {
                $violations[] = "{$className} must extend InputData";
            }

            $constructor = $reflection->getConstructor();
            if ($constructor === null || ! $constructor->isProtected()) {
                $violations[] = "{$className} must declare a protected constructor";
            }

            if (! $reflection->hasMethod('fromValidated')) {
                $violations[] = "{$className} must declare fromValidated()";
            } else {
                $method = $reflection->getMethod('fromValidated');
                if (! $method->isPublic() || ! $method->isStatic()) {
                    $violations[] = "{$className}::fromValidated() must be public static";
                }
            }

            if ($reflection->hasMethod('rules')) {
                $violations[] = "{$className} must not declare rules()";
            }
        } elseif (str_ends_with($shortName, 'Data')) {
            if (! $reflection->isSubclassOf(OutputData::class)) {
                $violations[] = "{$className} must extend OutputData";
            }

            if ($reflection->hasMethod('rules')) {
                $violations[] = "{$className} must not declare rules()";
            }
        } else {
            $violations[] = "{$className} must end in Input or Data";
        }
    }

    expect($violations)->toBeEmpty();
});

it('forbids direct DomainException throws in Actions in favor of ForumException subclasses', function (): void {
    $root = PackageInspector::packageRoot();
    $actionFiles = PackageInspector::sourceFiles(['Actions']);
    $violations = [];

    foreach ($actionFiles as $file) {
        $content = (string) file_get_contents("{$root}/{$file}");
        $references = PackageInspector::referencedClassNames($content);

        if (in_array('DomainException', $references, true)) {
            $violations[] = "{$file} must throw a Studeo\\Forum\\Exceptions\\ForumException subclass instead of raw DomainException";
        }
    }

    expect($violations)->toBeEmpty();
});
