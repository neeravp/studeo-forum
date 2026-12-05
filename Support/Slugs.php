<?php

declare(strict_types=1);

namespace Studeo\Forum\Support;

use Illuminate\Support\Str;

final class Slugs
{
    public static function normalize(
        ?string $explicitSlug,
        ?string $existingSlug,
        string $fallbackSource,
        string $fallbackPrefix,
        bool $appendRandomSuffix = false,
    ): string {
        if (self::isNonBlank($explicitSlug)) {
            $normalized = Str::slug((string) $explicitSlug);

            return $normalized !== '' ? $normalized : self::existingOrFallback($existingSlug, $fallbackPrefix);
        }

        if (self::isNonBlank($existingSlug)) {
            $normalized = Str::slug((string) $existingSlug);

            return $normalized !== '' ? $normalized : self::fallback($fallbackPrefix);
        }

        return self::fromSource($fallbackSource, $fallbackPrefix, $appendRandomSuffix);
    }

    public static function fallback(string $prefix): string
    {
        return "{$prefix}-".Str::lower(Str::random(6));
    }

    private static function fromSource(string $source, string $prefix, bool $appendRandomSuffix): string
    {
        $base = Str::slug($source);

        if ($appendRandomSuffix) {
            return ($base !== '' ? $base : $prefix).'-'.Str::lower(Str::random(6));
        }

        return $base !== '' ? $base : self::fallback($prefix);
    }

    private static function existingOrFallback(?string $existingSlug, string $fallbackPrefix): string
    {
        if (self::isNonBlank($existingSlug)) {
            $normalized = Str::slug((string) $existingSlug);

            if ($normalized !== '') {
                return $normalized;
            }
        }

        return self::fallback($fallbackPrefix);
    }

    private static function isNonBlank(?string $value): bool
    {
        return $value !== null && trim($value) !== '';
    }
}
