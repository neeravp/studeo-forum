<?php

declare(strict_types=1);

namespace Studeo\Forum\Support;

use Illuminate\Contracts\Config\Repository;

final class ForumSeoConfig
{
    public function __construct(
        private readonly Repository $config,
    ) {}

    public function baseUrl(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('forum.seo.base_url'),
        ]);
    }

    public function siteName(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('forum.seo.site_name'),
            $this->string('seo.site_name'),
        ]);
    }

    public function brandName(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('forum.seo.brand_name'),
            $this->string('forum.seo.site_name'),
        ]);
    }

    public function theme(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('forum.seo.theme'),
        ]);
    }

    public function accentColor(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('forum.seo.accent_color'),
        ]);
    }

    public function fallbackImageUrl(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('forum.seo.fallback_image_url'),
            $this->string('seo.og_images.card.fallback_image_url'),
        ]);
    }

    public function twitterSite(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('forum.seo.twitter_site'),
        ]);
    }

    /**
     * @param  list<string|null>  $candidates
     */
    private function firstNonBlank(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if ($this->isNonBlank($candidate)) {
                return trim((string) $candidate);
            }
        }

        return null;
    }

    private function string(string $key): ?string
    {
        $value = $this->config->get($key);

        if (! $this->isNonBlank($value)) {
            return null;
        }

        return trim((string) $value);
    }

    private function isNonBlank(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
