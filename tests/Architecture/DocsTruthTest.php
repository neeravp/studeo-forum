<?php

declare(strict_types=1);

use Studeo\Forum\Tests\Support\DocsInspector;
use Studeo\Forum\Tests\Support\PackageInspector;

it('keeps well-formed generated contents regions in README and API with valid heading anchors', function (): void {
    $root = PackageInspector::packageRoot();

    foreach (['README.md', 'API.md'] as $document) {
        $markdown = (string) file_get_contents("{$root}/{$document}");
        $lines = DocsInspector::extractContentsRegion($document);
        $anchors = DocsInspector::headingAnchors($markdown);

        expect($lines)->not->toBeEmpty();

        foreach ($lines as $line) {
            expect(preg_match('/^\s*- \[[^\]]+\]\(#([a-z0-9-]+)\)$/', $line, $match))->toBe(1)
                ->and($anchors)->toContain($match[1] ?? '');
        }
    }
});

it('matches the generated config-keys region in SPEC against config/forum.php', function (): void {
    expect(DocsInspector::parseTableRegion('SPEC.md', 'config-keys'))
        ->toBe([['Config Key', 'Type', 'Default'], ...DocsInspector::configFacts()]);
});

it('matches the generated abilities region in SPEC against ForumAbility cases', function (): void {
    expect(DocsInspector::parseTableRegion('SPEC.md', 'abilities'))
        ->toBe([['Case', 'Identifier'], ...DocsInspector::abilityFacts()]);
});

it('matches the generated screens region in SPEC against Screens', function (): void {
    expect(DocsInspector::parseTableRegion('SPEC.md', 'screens'))
        ->toBe([['Key', 'Route name', 'Path', 'Requires', 'Then'], ...DocsInspector::screenFacts()]);
});

it('matches the generated events region in SPEC against Events', function (): void {
    expect(DocsInspector::parseTableRegion('SPEC.md', 'events'))
        ->toBe([['Event', 'Constructor properties'], ...DocsInspector::eventFacts()]);
});

it('matches the generated routes region in SPEC against registered forum.api routes', function (): void {
    expect(DocsInspector::parseTableRegion('SPEC.md', 'routes'))
        ->toBe([['Method', 'Path', 'Route Name'], ...DocsInspector::routeFacts()]);
});

it('matches the generated actions region in API against Actions', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'actions'))
        ->toBe([['Action', 'Call', 'Callable without an actor'], ...DocsInspector::actionFacts()]);
});

it('matches the generated queries region in API against Queries', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'queries'))
        ->toBe([['Query', 'Call'], ...DocsInspector::queryFacts()]);
});

it('matches the generated data region in API against Data classes', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'data'))
        ->toBe([['Data class', 'Kind', 'Properties'], ...DocsInspector::dataFacts()]);
});

it('matches the generated enums region in API against Enums', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'enums'))
        ->toBe([['Enum', 'Case', 'Value'], ...DocsInspector::enumFacts()]);
});

it('matches the generated contracts region in API against Contracts', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'contracts'))
        ->toBe([['Contract', 'Member'], ...DocsInspector::contractFacts()]);
});

it('matches the generated services region in API against Services', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'services'))
        ->toBe([['Service', 'Method'], ...DocsInspector::serviceFacts()]);
});

it('matches the generated commands region in API against Console commands', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'commands'))
        ->toBe([['Command', 'Description'], ...DocsInspector::commandFacts()]);
});

it('matches the generated exceptions region in API against Exceptions', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'exceptions'))
        ->toBe([['Exception', 'Extends'], ...DocsInspector::exceptionFacts()]);
});

it('matches the generated rules region in API against Rules', function (): void {
    expect(DocsInspector::parseTableRegion('API.md', 'rules'))
        ->toBe([['Rule class', 'Call'], ...DocsInspector::ruleFacts()]);
});

it('names every model class in the Models section prose of API', function (): void {
    $root = PackageInspector::packageRoot();
    $api = DocsInspector::stripGeneratedRegions((string) file_get_contents("{$root}/API.md"));
    $models = array_map(
        static fn (string $file): string => basename($file, '.php'),
        PackageInspector::sourceFiles(['Models']),
    );

    expect($models)->not->toBeEmpty();

    foreach ($models as $model) {
        expect($api)->toContain($model);
    }
});

it('references only loadable Studeo Forum types in public documentation', function (): void {
    $root = PackageInspector::packageRoot();
    $documents = ['README.md', 'API.md', 'SPEC.md', 'DESIGN.md'];
    $found = [];

    foreach ($documents as $document) {
        $content = (string) file_get_contents("{$root}/{$document}");
        if (preg_match_all('/Studeo(?:\\\\{1,2}[A-Za-z_][A-Za-z0-9_]*)+(?:\\\\{1,2})?/', $content, $matches) > 0) {
            foreach ($matches[0] as $raw) {
                $normalized = str_replace('\\\\', '\\', $raw);
                if (! str_ends_with($normalized, '\\')) {
                    $found[] = $normalized;
                }
            }
        }
    }

    $unique = array_values(array_unique($found));
    $missing = array_values(array_filter(
        $unique,
        static fn (string $fqcn): bool => ! class_exists($fqcn) && ! interface_exists($fqcn) && ! enum_exists($fqcn),
    ));

    expect($unique)->not->toBeEmpty()
        ->and($missing)->toBe([]);
});

it('documents every registered publish tag and Artisan command across README, API and SPEC', function (): void {
    $root = PackageInspector::packageRoot();
    $publishTags = DocsInspector::registeredPublishTags();
    $commands = DocsInspector::commandNames();
    $documents = ['README.md', 'API.md', 'SPEC.md'];

    expect($publishTags)->not->toBeEmpty()
        ->and($commands)->not->toBeEmpty();

    foreach ($documents as $document) {
        $content = (string) file_get_contents("{$root}/{$document}");

        foreach ($publishTags as $tag) {
            expect($content)->toContain($tag);
        }

        foreach ($commands as $command) {
            expect($content)->toContain($command);
        }
    }
});

it('keeps repository metadata aligned with composer.json and community files', function (): void {
    $root = PackageInspector::packageRoot();
    /** @var array{license: string, require: array<string, string>, scripts: array<string, mixed>} $composer */
    $composer = json_decode((string) file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);
    $licenseNames = ['MIT' => 'MIT License'];
    $firstLicenseLine = strtok((string) file_get_contents("{$root}/LICENSE"), "\n");

    $contributing = (string) file_get_contents("{$root}/CONTRIBUTING.md");
    preg_match_all('/composer (?:run )?([a-z][a-z:-]*)/', $contributing, $scriptMatches);
    $namedScripts = array_values(array_diff(array_unique($scriptMatches[1]), ['install']));

    $changelog = (string) file_get_contents("{$root}/CHANGELOG.md");
    $security = (string) file_get_contents("{$root}/SECURITY.md");

    expect($licenseNames)->toHaveKey($composer['license'])
        ->and($firstLicenseLine)->toBe($licenseNames[$composer['license']])
        ->and($namedScripts)->not->toBeEmpty()
        ->and(array_diff($namedScripts, array_keys($composer['scripts'])))->toBe([])
        ->and($changelog)->toStartWith("# Changelog\n")->toContain("\n## [Unreleased]\n")
        ->and($security)->toContain('privately');
});

it('keeps the CI workflow aligned with test database ports, quality gates and PHP versions', function (): void {
    $root = PackageInspector::packageRoot();
    /** @var array{require: array<string, string>} $composer */
    $composer = json_decode((string) file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);
    $workflow = (string) file_get_contents("{$root}/.github/workflows/tests.yml");

    foreach (['phpunit.xml.dist', 'phpunit.mysql.xml.dist'] as $configFile) {
        $xml = simplexml_load_file("{$root}/{$configFile}");
        $ports = $xml === false ? [] : ($xml->xpath('//env[@name="DB_PORT"]/@value') ?: []);

        expect($ports)->toHaveCount(1);
        $port = (string) ($ports[0] ?? '');
        expect(preg_match("/-\s*'?{$port}:{$port}'?/", $workflow))->toBe(1);
    }

    expect($composer['require']['php'])->toBe('^8.4')
        ->and($workflow)->toContain("php: ['8.4', '8.5']")
        ->and($workflow)->toContain('vendor/bin/pest < /dev/null')
        ->and($workflow)->toContain('vendor/bin/pest -c phpunit.mysql.xml.dist < /dev/null')
        ->and($workflow)->toContain('vendor/bin/pint --test')
        ->and($workflow)->toContain('vendor/bin/phpstan analyse')
        ->and($workflow)->toContain('vendor/bin/check');
});

it('forbids private paths and unfinished doc placeholders across committed markdown files', function (): void {
    $root = PackageInspector::packageRoot();
    $documents = ['README.md', 'DESIGN.md', 'SPEC.md', 'API.md', 'CHANGELOG.md', 'CONTRIBUTING.md', 'SECURITY.md'];
    $forbidden = ['.ai/', 'dev/agent', 'dev/reviewer', 'AGENTS.md', '/Users/', 'C:\\Users\\', '<!-- TODO(docs):'];
    $violations = [];

    foreach ($documents as $document) {
        $content = (string) file_get_contents("{$root}/{$document}");

        foreach ($forbidden as $pattern) {
            if (str_contains($content, $pattern)) {
                $violations[] = "{$document} contains forbidden private pattern {$pattern}";
            }
        }
    }

    expect($violations)->toBeEmpty();
});
