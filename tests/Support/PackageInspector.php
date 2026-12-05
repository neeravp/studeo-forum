<?php

declare(strict_types=1);

namespace Studeo\Forum\Tests\Support;

use PhpToken;
use Symfony\Component\Process\Process;

final class PackageInspector
{
    private const array SKIPPED_ENTRIES = [
        'vendor',
        'node_modules',
        '.git',
        '.pest',
        'composer.lock',
        '.phpunit.result.cache',
        '.DS_Store',
    ];

    public static function packageRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @param  list<string>  $directories
     * @param  list<string>  $rootFiles
     * @return list<string>
     */
    public static function sourceFiles(array $directories, array $rootFiles = []): array
    {
        $root = self::packageRoot();
        $collected = [];

        foreach ($directories as $directory) {
            $directoryPath = "{$root}/{$directory}";
            if (! is_dir($directoryPath)) {
                continue;
            }

            self::collectPhpFiles($directoryPath, $root, $collected);
        }

        foreach ($rootFiles as $file) {
            if (is_file("{$root}/{$file}")) {
                $collected[] = $file;
            }
        }

        $unique = array_values(array_unique($collected));
        sort($unique);

        return $unique;
    }

    public static function classNameFromSource(string $content): ?string
    {
        $tokens = array_values(PhpToken::tokenize($content));
        $namespace = '';
        $count = count($tokens);
        $previousSignificant = null;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (self::isIgnorableToken($token)) {
                continue;
            }

            if ($token->is(T_NAMESPACE)) {
                $namespace = self::readNamespace($tokens, $i + 1);
                $previousSignificant = $token;

                continue;
            }

            if (self::isTypeDeclaration($token, $previousSignificant)) {
                $shortName = self::nextIdentifier($tokens, $i + 1);
                if ($shortName !== null) {
                    return $namespace !== '' ? "{$namespace}\\{$shortName}" : $shortName;
                }
            }

            $previousSignificant = $token;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function importedClasses(string $content): array
    {
        $tokens = array_values(PhpToken::tokenize($content));
        $count = count($tokens);
        $braceDepth = 0;
        $imports = [];

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === '{' || $token->is(T_CURLY_OPEN) || $token->is(T_DOLLAR_OPEN_CURLY_BRACES)) {
                $braceDepth++;

                continue;
            }

            if ($token->text === '}') {
                $braceDepth = max(0, $braceDepth - 1);

                continue;
            }

            if ($braceDepth === 0 && $token->is(T_USE)) {
                [$parsed, $endIndex] = self::readUseStatement($tokens, $i + 1);
                array_push($imports, ...$parsed);
                $i = $endIndex;
            }
        }

        return array_values(array_unique($imports));
    }

    /**
     * @return list<string>
     */
    public static function referencedClassNames(string $content): array
    {
        $references = self::importedClasses($content);
        $tokens = PhpToken::tokenize($content);

        foreach ($tokens as $token) {
            if ($token->is(T_NAME_FULLY_QUALIFIED)) {
                $references[] = ltrim($token->text, '\\');
            }
        }

        $unique = array_values(array_unique($references));
        sort($unique);

        return $unique;
    }

    /**
     * @return list<string>
     */
    public static function standaloneFunctionCalls(string $content): array
    {
        $tokens = array_values(PhpToken::tokenize($content));
        $count = count($tokens);
        $calls = [];
        $previousSignificant = null;
        $attributeDepth = 0;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (self::isIgnorableToken($token)) {
                continue;
            }

            if ($token->is(T_ATTRIBUTE)) {
                $attributeDepth++;
                $previousSignificant = $token;

                continue;
            }

            if ($attributeDepth > 0) {
                $attributeDepth = self::updateBracketDepth($token, $attributeDepth);
                $previousSignificant = $token;

                continue;
            }

            if ($token->is(T_EXIT)) {
                $calls[] = strtolower($token->text);
                $previousSignificant = $token;

                continue;
            }

            if ($token->is(T_ECHO)) {
                $calls[] = 'echo';
                $previousSignificant = $token;

                continue;
            }

            if ($token->is(T_PRINT)) {
                $calls[] = 'print';
                $previousSignificant = $token;

                continue;
            }

            if (self::isStandaloneCallCandidate($token, $previousSignificant, $tokens, $i)) {
                $calls[] = ltrim(strtolower($token->text), '\\');
            }

            $previousSignificant = $token;
        }

        return array_values(array_unique($calls));
    }

    public static function containsMethodCall(string $content, string $methodName): bool
    {
        $tokens = array_values(PhpToken::tokenize($content));
        $count = count($tokens);
        $previousSignificant = null;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (self::isIgnorableToken($token)) {
                continue;
            }

            if ($token->is(T_STRING)
                && $token->text === $methodName
                && $previousSignificant !== null
                && $previousSignificant->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
                && self::nextSignificantText($tokens, $i + 1) === '('
            ) {
                return true;
            }

            $previousSignificant = $token;
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function trackedFiles(string $root): array
    {
        $gitTracked = self::queryGitTrackedFiles($root);
        if ($gitTracked !== null) {
            return $gitTracked;
        }

        return self::scanFiles($root);
    }

    /**
     * @return list<string>
     */
    public static function scanFiles(string $root): array
    {
        $realRoot = realpath($root) ?: $root;
        $files = [];

        self::collectScannedFiles($realRoot, $realRoot, $files);
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return list<string>|null
     */
    private static function queryGitTrackedFiles(string $root): ?array
    {
        $process = new Process(['git', '-c', "safe.directory={$root}", 'ls-files'], $root);
        $process->setInput('');
        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        $output = trim($process->getOutput());
        if ($output === '') {
            return [];
        }

        $lines = preg_split('/\R/', $output) ?: [];
        $files = array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @param  list<string>  $files
     */
    private static function collectPhpFiles(string $directory, string $root, array &$files): void
    {
        $entries = scandir($directory) ?: [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $fullPath = $directory.'/'.$entry;
            if (is_dir($fullPath)) {
                self::collectPhpFiles($fullPath, $root, $files);

                continue;
            }

            if (str_ends_with($entry, '.php')) {
                $files[] = ltrim(substr($fullPath, strlen($root)), '/');
            }
        }
    }

    /**
     * @param  list<string>  $files
     */
    private static function collectScannedFiles(string $directory, string $root, array &$files): void
    {
        $entries = scandir($directory) ?: [];

        foreach ($entries as $entry) {
            if (self::shouldSkipEntry($entry)) {
                continue;
            }

            $fullPath = $directory.'/'.$entry;
            if (is_dir($fullPath)) {
                self::collectScannedFiles($fullPath, $root, $files);

                continue;
            }

            $files[] = ltrim(substr($fullPath, strlen($root)), '/');
        }
    }

    private static function shouldSkipEntry(string $entry): bool
    {
        return in_array($entry, ['.', '..'], true) || in_array($entry, self::SKIPPED_ENTRIES, true);
    }

    private static function isIgnorableToken(PhpToken $token): bool
    {
        return $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]);
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function readNamespace(array $tokens, int $startIndex): string
    {
        $count = count($tokens);
        for ($i = $startIndex; $i < $count; $i++) {
            $token = $tokens[$i];
            if (self::isIgnorableToken($token)) {
                continue;
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED])) {
                return ltrim($token->text, '\\');
            }

            return '';
        }

        return '';
    }

    private static function isTypeDeclaration(PhpToken $token, ?PhpToken $previousSignificant): bool
    {
        if (! $token->is([T_CLASS, T_INTERFACE, T_ENUM])) {
            return false;
        }

        if ($previousSignificant === null) {
            return true;
        }

        return ! $previousSignificant->is([T_DOUBLE_COLON, T_NEW]);
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function nextIdentifier(array $tokens, int $startIndex): ?string
    {
        $count = count($tokens);
        for ($i = $startIndex; $i < $count; $i++) {
            $token = $tokens[$i];
            if (self::isIgnorableToken($token)) {
                continue;
            }

            return $token->is(T_STRING) ? $token->text : null;
        }

        return null;
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return array{0: list<string>, 1: int}
     */
    private static function readUseStatement(array $tokens, int $startIndex): array
    {
        $count = count($tokens);
        $collected = [];
        $endIndex = $startIndex;

        for ($i = $startIndex; $i < $count; $i++) {
            $endIndex = $i;
            $token = $tokens[$i];

            if ($token->text === ';') {
                break;
            }

            if ($token->text === '(' && $collected === []) {
                return [[], $i];
            }

            if (! self::isIgnorableToken($token)) {
                $collected[] = $token;
            }
        }

        if ($collected === [] || $collected[0]->is([T_FUNCTION, T_CONST])) {
            return [[], $endIndex];
        }

        return [self::parseImportTokens($collected), $endIndex];
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return list<string>
     */
    private static function parseImportTokens(array $tokens): array
    {
        $raw = implode(' ', array_map(static fn (PhpToken $token): string => $token->text, $tokens));
        $normalized = preg_replace('/\s*([\\\{},])\s*/', '$1', $raw) ?? $raw;

        if (preg_match('/^([^\{]+)\{([^\}]+)\}$/', $normalized, $matches) === 1) {
            $prefix = rtrim(ltrim($matches[1], '\\'), '\\');
            $items = explode(',', $matches[2]);

            return array_values(array_filter(array_map(
                static function (string $item) use ($prefix): string {
                    $clean = self::stripAlias($item);

                    return $clean !== '' ? "{$prefix}\\{$clean}" : '';
                },
                $items,
            )));
        }

        $items = explode(',', $normalized);

        return array_values(array_filter(array_map(
            static fn (string $item): string => self::stripAlias($item),
            $items,
        )));
    }

    private static function stripAlias(string $item): string
    {
        $withoutAlias = preg_replace('/\s+as\s+[A-Za-z_][A-Za-z0-9_]*$/i', '', trim($item)) ?? trim($item);

        return ltrim(trim($withoutAlias), '\\');
    }

    private static function updateBracketDepth(PhpToken $token, int $depth): int
    {
        if ($token->text === '[') {
            return $depth + 1;
        }

        if ($token->text === ']') {
            return max(0, $depth - 1);
        }

        return $depth;
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function isStandaloneCallCandidate(
        PhpToken $token,
        ?PhpToken $previousSignificant,
        array $tokens,
        int $index,
    ): bool {
        if (! $token->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED])) {
            return false;
        }

        if ($previousSignificant !== null && $previousSignificant->is([
            T_OBJECT_OPERATOR,
            T_NULLSAFE_OBJECT_OPERATOR,
            T_DOUBLE_COLON,
            T_FUNCTION,
            T_NEW,
            T_CLASS,
            T_EXTENDS,
            T_IMPLEMENTS,
            T_CONST,
        ])) {
            return false;
        }

        return self::nextSignificantText($tokens, $index + 1) === '(';
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function nextSignificantText(array $tokens, int $startIndex): ?string
    {
        $count = count($tokens);
        for ($i = $startIndex; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! self::isIgnorableToken($token)) {
                return $token->text;
            }
        }

        return null;
    }
}
