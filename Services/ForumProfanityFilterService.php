<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Illuminate\Filesystem\Filesystem;

final class ForumProfanityFilterService
{
    /**
     * @var array<int, string>|null
     */
    private static ?array $cachedKeywords = null;

    private static ?string $cachedSignature = null;

    public function __construct(private readonly Filesystem $files = new Filesystem) {}

    public static function clearCache(): void
    {
        self::$cachedKeywords = null;
        self::$cachedSignature = null;
    }

    /**
     * Inspect text for banned keywords and profanity.
     */
    public function containsProfanity(string $text): bool
    {
        if (! $this->isAutoFilterEnabled()) {
            return false;
        }

        $keywords = $this->loadBannedKeywords();
        $normalizedText = mb_strtolower($text);

        return $this->containsBannedKeyword($keywords, $normalizedText, $text);
    }

    /**
     * Load banned keywords from configured file or fallback config with in-memory memoization.
     *
     * @return array<int, string>
     */
    public function loadBannedKeywords(): array
    {
        $signature = $this->configurationSignature();

        if ($this->hasFreshCache($signature)) {
            return self::$cachedKeywords ?? [];
        }

        $keywords = $this->loadKeywordsFromFile() ?: $this->loadKeywordsFromConfig();
        self::$cachedSignature = $signature;

        return self::$cachedKeywords = array_values(array_unique($keywords));
    }

    /**
     * Determine if content exceeds link thresholds.
     */
    public function exceedsLinkLimit(string $text): bool
    {
        $maxLinks = $this->getMaxAllowedLinks();

        return $this->countLinks($text) > $maxLinks;
    }

    /**
     * Count hyperlinks within text content.
     */
    public function countLinks(string $text): int
    {
        preg_match_all('/<a\s+href(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^>\s]+))?|https?:\/\/[^\s<]+/i', $text, $matches);

        return count($matches[0] ?? []);
    }

    private function isAutoFilterEnabled(): bool
    {
        return (bool) config('forum.moderation.auto_filter_profanity', true);
    }

    private function hasFreshCache(string $signature): bool
    {
        return self::$cachedKeywords !== null && self::$cachedSignature === $signature;
    }

    private function configurationSignature(): string
    {
        $filePath = config('forum.moderation.banned_words_file');
        $keywords = config('forum.moderation.banned_keywords', []);

        return (is_string($filePath) ? $filePath : '').'|'.implode("\n", is_array($keywords) ? $keywords : []);
    }

    private function matchesKeyword(string $normalizedText, string $rawText, string $keyword): bool
    {
        $trimmed = mb_strtolower(trim($keyword));
        if ($trimmed === '') {
            return false;
        }

        return $this->isCompoundPhrase($trimmed)
            ? $this->matchesSubstring($normalizedText, $trimmed)
            : $this->matchesWordBoundary($rawText, $trimmed);
    }

    /**
     * @param  array<int, string>  $keywords
     */
    private function containsBannedKeyword(array $keywords, string $normalizedText, string $rawText): bool
    {
        return array_filter(
            $keywords,
            fn (string $keyword): bool => $this->matchesKeyword($normalizedText, $rawText, $keyword),
        ) !== [];
    }

    private function isCompoundPhrase(string $keyword): bool
    {
        return str_contains($keyword, ' ') || str_contains($keyword, '-');
    }

    private function matchesSubstring(string $text, string $phrase): bool
    {
        return str_contains($text, $phrase);
    }

    private function matchesWordBoundary(string $text, string $word): bool
    {
        $pattern = '/\b'.preg_quote($word, '/').'\b/iu';

        return preg_match($pattern, $text) === 1;
    }

    /**
     * @return array<int, string>
     */
    private function loadKeywordsFromFile(): array
    {
        $filePath = config('forum.moderation.banned_words_file');
        if (! is_string($filePath)) {
            return [];
        }

        if (! $this->files->isFile($filePath)) {
            return [];
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $this->files->get($filePath)));

        return array_values(array_filter(
            array_map(trim(...), $lines),
            fn (string $line): bool => $this->isUsableBannedWord($line)
        ));
    }

    private function isUsableBannedWord(string $line): bool
    {
        return $line !== '' && ! str_starts_with($line, '#');
    }

    /**
     * @return array<int, string>
     */
    private function loadKeywordsFromConfig(): array
    {
        return config('forum.moderation.banned_keywords', []);
    }

    private function getMaxAllowedLinks(): int
    {
        return (int) config('forum.moderation.max_links_per_reply', 3);
    }
}
