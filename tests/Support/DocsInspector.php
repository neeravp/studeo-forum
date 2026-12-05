<?php

declare(strict_types=1);

namespace Studeo\Forum\Tests\Support;

use BackedEnum;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Events\EventServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionType;
use RuntimeException;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Screens;
use Studeo\Forum\Support\PublicAction;

final class DocsInspector
{
    public static function packageRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function normalizePath(string $path): string
    {
        $converted = str_replace('\\', '/', $path);
        $isAbsolute = str_starts_with($converted, '/');
        $segments = array_filter(explode('/', $converted), static fn (string $segment): bool => $segment !== '' && $segment !== '.');
        $resolved = [];

        foreach ($segments as $segment) {
            if ($segment === '..') {
                array_pop($resolved);

                continue;
            }

            $resolved[] = $segment;
        }

        return ($isAbsolute ? '/' : '').implode('/', $resolved);
    }

    public static function normalizeRootPath(string $value, string $root): string
    {
        $prefixes = self::rootPrefixes($root);
        $candidates = self::pathCandidates($value);

        foreach ($candidates as $candidate) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($candidate, $prefix)) {
                    return substr($candidate, strlen($prefix));
                }
            }
        }

        return $value;
    }

    public static function formatDefault(mixed $value, string $root): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => (string) $value,
            is_string($value) => "'".self::normalizeRootPath($value, $root)."'",
            $value instanceof BackedEnum => (new ReflectionClass($value))->getShortName().'::'.$value->name,
            is_array($value) => '['.implode(', ', array_map(
                static fn (mixed $item): string => self::formatDefault($item, $root),
                $value,
            )).']',
            default => get_debug_type($value),
        };
    }

    public static function typeOf(?ReflectionType $type): string
    {
        if ($type === null) {
            return 'mixed';
        }

        return (string) preg_replace('/(?:\\\\?[A-Za-z_][A-Za-z0-9_]*\\\\)+/', '', (string) $type);
    }

    public static function signatureOf(ReflectionMethod $method, string $root): string
    {
        $parameters = array_map(
            static fn (ReflectionParameter $parameter): string => self::formatParameter($parameter, $root),
            $method->getParameters(),
        );

        $call = $method->getName().'('.implode(', ', $parameters).')';

        if ($method->isConstructor()) {
            return $call;
        }

        return $call.': '.self::typeOf($method->getReturnType());
    }

    /**
     * @return list<class-string>
     */
    public static function classesOf(string $folder): array
    {
        $root = self::packageRoot();
        $files = glob("{$root}/{$folder}/*.php") ?: [];
        sort($files, SORT_STRING);

        $classes = [];

        foreach ($files as $file) {
            $candidate = 'Studeo\\Forum\\'.$folder.'\\'.basename($file, '.php');
            if (self::isLoadableType($candidate)) {
                /** @var class-string $candidate */
                $classes[] = $candidate;
            }
        }

        return $classes;
    }

    /**
     * @return list<list<string>>
     */
    public static function parseTableRegion(string $document, string $region): array
    {
        $lines = self::regionLines($document, $region);
        $rows = [];

        foreach ($lines as $rawLine) {
            $parsed = self::parseTableRow($rawLine);
            if ($parsed !== null) {
                $rows[] = $parsed;
            }
        }

        return $rows;
    }

    public static function stripGeneratedRegions(string $content): string
    {
        return (string) preg_replace('/<!-- generated:([a-z0-9-]+) -->.*?<!-- \/generated:\1 -->/s', '', $content);
    }

    /**
     * @return list<string>
     */
    public static function extractContentsRegion(string $document): array
    {
        $lines = self::regionLines($document, 'contents');

        return array_values(array_filter(
            array_map(static fn (string $line): string => trim($line, "\r\n"), $lines),
            static fn (string $line): bool => $line !== '',
        ));
    }

    /**
     * @return list<string>
     */
    public static function headingAnchors(string $markdown): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $anchors = [];
        $seen = [];
        $inFence = false;

        foreach ($lines as $line) {
            if (self::isFenceLine($line)) {
                $inFence = ! $inFence;

                continue;
            }

            if ($inFence) {
                continue;
            }

            $slug = self::headingSlug($line);
            if ($slug === null) {
                continue;
            }

            $count = $seen[$slug] ?? 0;
            $seen[$slug] = $count + 1;
            $anchors[] = $count === 0 ? $slug : "{$slug}-{$count}";
        }

        return $anchors;
    }

    /**
     * @return list<list<string>>
     */
    public static function configFacts(): array
    {
        $root = self::packageRoot();
        /** @var array<string, mixed> $config */
        $config = require "{$root}/config/forum.php";

        return self::flattenConfig($config, $root);
    }

    /**
     * @return list<list<string>>
     */
    public static function abilityFacts(): array
    {
        return array_map(
            static fn (ForumAbility $ability): array => [$ability->name, $ability->value],
            ForumAbility::cases(),
        );
    }

    /**
     * @return list<list<string>>
     */
    public static function actionFacts(): array
    {
        $root = self::packageRoot();
        $rows = [];

        foreach (self::classesOf('Actions') as $class) {
            $reflection = new ReflectionClass($class);
            $attributes = $reflection->getAttributes(PublicAction::class);
            $reason = $attributes === [] ? '-' : $attributes[0]->newInstance()->reason;
            $rows[] = [
                $reflection->getShortName(),
                self::signatureOf($reflection->getMethod('__invoke'), $root),
                $reason,
            ];
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function queryFacts(): array
    {
        $root = self::packageRoot();
        $rows = [];

        foreach (self::classesOf('Queries') as $class) {
            $reflection = new ReflectionClass($class);
            $rows[] = [
                $reflection->getShortName(),
                self::signatureOf($reflection->getMethod('__invoke'), $root),
            ];
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function dataFacts(): array
    {
        $rows = [];

        foreach (self::classesOf('Data') as $class) {
            $reflection = new ReflectionClass($class);
            $parent = $reflection->getParentClass();
            $parentName = $parent !== false ? $parent->getShortName() : '';
            $kind = match ($parentName) {
                'InputData' => 'input',
                'OutputData' => 'output',
                default => 'other',
            };

            $properties = array_map(
                static fn (ReflectionParameter $parameter): string => self::typeOf($parameter->getType()).' $'.$parameter->getName(),
                $reflection->getConstructor()?->getParameters() ?? [],
            );

            $rows[] = [
                $reflection->getShortName(),
                $kind,
                $properties === [] ? 'none' : implode(', ', $properties),
            ];
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function enumFacts(): array
    {
        $rows = [];

        foreach (self::classesOf('Enums') as $class) {
            if (! enum_exists($class)) {
                continue;
            }

            $reflection = new ReflectionEnum($class);

            foreach ($reflection->getCases() as $case) {
                if ($case instanceof ReflectionEnumBackedCase) {
                    $rows[] = [
                        $reflection->getShortName(),
                        $case->getName(),
                        (string) $case->getBackingValue(),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function contractFacts(): array
    {
        $root = self::packageRoot();
        $rows = [];

        foreach (self::classesOf('Contracts') as $class) {
            $reflection = new ReflectionClass($class);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $rows[] = [
                    $reflection->getShortName(),
                    self::signatureOf($method, $root),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function serviceFacts(): array
    {
        $root = self::packageRoot();
        $rows = [];

        foreach (self::classesOf('Services') as $class) {
            $reflection = new ReflectionClass($class);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isConstructor() || $method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $rows[] = [
                    $reflection->getShortName(),
                    self::signatureOf($method, $root),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function commandFacts(): array
    {
        $rows = [];

        foreach (self::classesOf('Console') as $class) {
            $defaults = (new ReflectionClass($class))->getDefaultProperties();
            $signature = $defaults['signature'] ?? '';
            $description = $defaults['description'] ?? '';

            $rows[] = [
                is_string($signature) ? $signature : '',
                is_string($description) ? $description : '',
            ];
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function screenFacts(): array
    {
        $previous = Container::getInstance();
        $container = new Container;
        $container->instance('config', new Repository([]));
        Container::setInstance($container);

        try {
            $screens = Screens::all();
        } finally {
            Container::setInstance($previous);
        }

        $rows = [];

        foreach ($screens as $key => $screen) {
            $then = array_map(
                static fn (string $verb, string $target): string => "{$verb}={$target}",
                array_keys($screen['then']),
                $screen['then'],
            );
            $rows[] = [
                $key,
                $screen['name'],
                $screen['path'],
                implode(', ', $screen['requires']),
                $then === [] ? '-' : implode(', ', $then),
            ];
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function eventFacts(): array
    {
        $rows = [];

        foreach (self::classesOf('Events') as $class) {
            $reflection = new ReflectionClass($class);
            $properties = array_map(
                static fn (ReflectionParameter $parameter): string => self::typeOf($parameter->getType()).' $'.$parameter->getName(),
                $reflection->getConstructor()?->getParameters() ?? [],
            );

            $rows[] = [
                $reflection->getShortName(),
                $properties === [] ? 'none' : implode(', ', $properties),
            ];
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function routeFacts(): array
    {
        $root = self::packageRoot();
        $previousContainer = Container::getInstance();
        $previousFacadeApp = Facade::getFacadeApplication();
        $previousPublishes = ServiceProvider::$publishes;
        $previousPublishGroups = ServiceProvider::$publishGroups;

        /** @var array<string, mixed> $config */
        $config = require "{$root}/config/forum.php";
        $config['routes'] = array_merge(
            is_array($config['routes'] ?? null) ? $config['routes'] : [],
            ['enabled' => true],
        );

        $app = new Application($root);
        $app->instance('config', new Repository(['forum' => $config]));
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
        Facade::clearResolvedInstances();

        try {
            Forum::flushState();
            ServiceProvider::$publishes = [];
            ServiceProvider::$publishGroups = [];
            (new FilesystemServiceProvider($app))->register();
            (new EventServiceProvider($app))->register();
            (new RoutingServiceProvider($app))->register();

            $provider = new ForumServiceProvider($app);
            $provider->register();
            $provider->boot();

            /** @var Router $router */
            $router = $app->make('router');
            $collected = [];

            foreach ($router->getRoutes()->getRoutes() as $route) {
                $name = $route->getName();
                if (! is_string($name) || ! str_starts_with($name, 'forum.api.')) {
                    continue;
                }

                $methods = array_values(array_filter(
                    $route->methods(),
                    static fn (string $method): bool => $method !== 'HEAD',
                ));
                $collected[$name] = [
                    implode('|', $methods),
                    '/'.ltrim($route->uri(), '/'),
                    $name,
                ];
            }

            ksort($collected, SORT_STRING);

            return array_values($collected);
        } finally {
            Forum::flushState();
            ServiceProvider::$publishes = $previousPublishes;
            ServiceProvider::$publishGroups = $previousPublishGroups;
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($previousFacadeApp);
            Container::setInstance($previousContainer);
        }
    }

    /**
     * @return list<list<string>>
     */
    public static function exceptionFacts(): array
    {
        $rows = [];

        foreach (self::classesOf('Exceptions') as $class) {
            $reflection = new ReflectionClass($class);
            $parent = $reflection->getParentClass();
            $rows[] = [
                $reflection->getShortName(),
                $parent !== false ? $parent->getShortName() : '-',
            ];
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    public static function ruleFacts(): array
    {
        $root = self::packageRoot();
        $rows = [];

        foreach (self::classesOf('Rules') as $class) {
            $reflection = new ReflectionClass($class);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isConstructor() || $method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $rows[] = [
                    $reflection->getShortName(),
                    self::signatureOf($method, $root),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    public static function registeredPublishTags(): array
    {
        $root = self::packageRoot();
        $previousContainer = Container::getInstance();
        $previousPublishes = ServiceProvider::$publishes;
        $previousPublishGroups = ServiceProvider::$publishGroups;

        $app = new Application($root);
        $app->instance('config', new Repository([]));
        Container::setInstance($app);

        try {
            Forum::flushState();
            ServiceProvider::$publishes = [];
            ServiceProvider::$publishGroups = [];
            (new ForumServiceProvider($app))->boot();

            $tags = [];

            foreach (ServiceProvider::publishableGroups() as $group) {
                if (is_string($group) && ServiceProvider::pathsToPublish(ForumServiceProvider::class, $group) !== []) {
                    $tags[] = $group;
                }
            }

            sort($tags, SORT_STRING);

            return $tags;
        } finally {
            Forum::flushState();
            Container::setInstance($previousContainer);
            ServiceProvider::$publishes = $previousPublishes;
            ServiceProvider::$publishGroups = $previousPublishGroups;
        }
    }

    /**
     * @return list<string>
     */
    public static function commandNames(): array
    {
        $names = array_map(
            static fn (array $row): string => explode(' ', trim($row[0]))[0],
            self::commandFacts(),
        );

        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * @return list<string>
     */
    private static function rootPrefixes(string $root): array
    {
        $realRoot = realpath($root) ?: $root;

        return array_values(array_unique([
            rtrim(self::normalizePath($realRoot), '/').'/',
            rtrim(self::normalizePath($root), '/').'/',
        ]));
    }

    /**
     * @return list<string>
     */
    private static function pathCandidates(string $value): array
    {
        $candidates = [self::normalizePath($value)];
        $realValue = realpath($value);

        if (is_string($realValue)) {
            $candidates[] = self::normalizePath($realValue);
        }

        return array_values(array_unique($candidates));
    }

    private static function formatParameter(ReflectionParameter $parameter, string $root): string
    {
        $base = self::typeOf($parameter->getType()).' $'.$parameter->getName();

        if (! $parameter->isDefaultValueAvailable()) {
            return $base;
        }

        return $base.' = '.self::formatDefault($parameter->getDefaultValue(), $root);
    }

    private static function isLoadableType(string $name): bool
    {
        return class_exists($name) || interface_exists($name) || enum_exists($name);
    }

    /**
     * @return list<string>
     */
    private static function regionLines(string $document, string $region): array
    {
        $path = self::packageRoot().'/'.$document;
        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException("Could not read {$document}");
        }

        $openMarker = "<!-- generated:{$region} -->";
        $closeMarker = "<!-- /generated:{$region} -->";
        $lines = explode("\n", $content);
        $openIndexes = self::markerIndexes($lines, $openMarker);
        $closeIndexes = self::markerIndexes($lines, $closeMarker);

        if (count($openIndexes) !== 1 || count($closeIndexes) !== 1 || $closeIndexes[0] <= $openIndexes[0]) {
            throw new RuntimeException("Region {$region} marker missing or malformed in {$document}");
        }

        return array_slice($lines, $openIndexes[0] + 1, $closeIndexes[0] - $openIndexes[0] - 1);
    }

    /**
     * @param  list<string>  $lines
     * @return list<int>
     */
    private static function markerIndexes(array $lines, string $marker): array
    {
        $indexes = [];

        foreach ($lines as $index => $line) {
            if (trim($line, "\r") === $marker) {
                $indexes[] = $index;
            }
        }

        return $indexes;
    }

    /**
     * @return list<string>|null
     */
    private static function parseTableRow(string $rawLine): ?array
    {
        $trimmed = trim($rawLine, " \t\r\n");

        if (! str_starts_with($trimmed, '|')) {
            return null;
        }

        $inner = self::stripOuterPipes($trimmed);
        $rawCells = preg_split('/(?<!\\\\)\|/', $inner);

        if ($rawCells === false) {
            return null;
        }

        $cells = array_map(static fn (string $cell): string => self::cleanTableCell($cell), $rawCells);

        return self::isSeparatorRow($cells) ? null : $cells;
    }

    private static function stripOuterPipes(string $line): string
    {
        $stripped = str_starts_with($line, '|') ? substr($line, 1) : $line;

        if (str_ends_with($stripped, '|') && ! str_ends_with($stripped, '\|')) {
            return substr($stripped, 0, -1);
        }

        return $stripped;
    }

    private static function cleanTableCell(string $rawCell): string
    {
        $cell = trim($rawCell);

        if (str_starts_with($cell, '`') && str_ends_with($cell, '`') && strlen($cell) >= 2) {
            $cell = substr($cell, 1, -1);
        }

        return str_replace('\|', '|', $cell);
    }

    /**
     * @param  list<string>  $cells
     */
    private static function isSeparatorRow(array $cells): bool
    {
        if ($cells === []) {
            return false;
        }

        foreach ($cells as $cell) {
            if (trim($cell, '-:') !== '') {
                return false;
            }
        }

        return true;
    }

    private static function isFenceLine(string $line): bool
    {
        $trimmed = ltrim($line);

        return str_starts_with($trimmed, '```') || str_starts_with($trimmed, '~~~');
    }

    private static function headingSlug(string $line): ?string
    {
        if (preg_match('/^#{2,6}\s+(.+?)\s*$/', $line, $matches) !== 1) {
            return null;
        }

        $heading = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $matches[1]) ?? $matches[1];
        $heading = str_replace('`', '', $heading);
        $lowered = mb_strtolower($heading);
        $cleaned = preg_replace('/[^\p{L}\p{N} _-]/u', '', $lowered) ?? $lowered;

        return str_replace(' ', '-', $cleaned);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<list<string>>
     */
    private static function flattenConfig(array $values, string $root, string $prefix = ''): array
    {
        $rows = [];

        foreach ($values as $key => $value) {
            $name = $prefix.$key;

            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                /** @var array<string, mixed> $value */
                array_push($rows, ...self::flattenConfig($value, $root, "{$name}."));

                continue;
            }

            $rows[] = [
                $name,
                get_debug_type($value),
                self::formatDefault($value, $root),
            ];
        }

        return $rows;
    }
}
