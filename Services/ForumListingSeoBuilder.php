<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Studeo\Forum\Screens;
use Studeo\Forum\Support\ForumSeoConfig;
use Studeo\Seo\Data\BreadcrumbItemData;
use Studeo\Seo\Data\SeoMetaData;
use Studeo\Seo\Services\CanonicalUrlNormalizer;
use Studeo\Seo\Services\JsonLdBuilder;
use Studeo\Seo\Services\OgImageGenerator;
use Studeo\Seo\Services\SeoMetadataBuilder;

final class ForumListingSeoBuilder
{
    public function __construct(
        private readonly ForumGuestAccessService $guestAccess,
        private readonly ForumSeoConfig $seoConfig,
        private readonly CanonicalUrlNormalizer $urls,
        private readonly JsonLdBuilder $jsonLd,
        private readonly SeoMetadataBuilder $seoBuilder,
        private readonly OgImageGenerator $ogImages,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  list<array<string, mixed>|null>  $extraSchemas
     */
    public function buildListing(
        string $path,
        array $query,
        string $defaultSort,
        string $sortParam,
        string $title,
        ?string $description,
        bool $isPublic,
        ?string $baseUrl,
        array $extraSchemas = [],
        bool $generateImage = true,
    ): SeoMetaData {
        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);
        $listing = $this->urls->normalizeListing($path, $query, $defaultSort, 'page', $sortParam, $isPublic, $resolvedBaseUrl);

        if (! $isPublic) {
            return $this->seoBuilder->buildMeta($listing->canonicalUrl, isPublic: false, baseUrl: $resolvedBaseUrl);
        }

        $imageUrl = $this->resolveImageUrl($listing->canonicalUrl, $title, $description, $resolvedBaseUrl, $generateImage);
        $webPage = $this->jsonLd->webPage($title, $listing->canonicalUrl, $description, siteName: $this->seoConfig->siteName(), isPublic: true);

        return $this->seoBuilder->buildMeta(
            canonicalUrlOrPath: $listing->canonicalUrl,
            title: $title,
            markdownOrDescription: $description,
            robots: $listing->robots,
            siteName: $this->seoConfig->siteName(),
            imageUrl: $imageUrl,
            twitterSite: $this->seoConfig->twitterSite(),
            jsonLd: [$webPage, ...$extraSchemas],
            isPublic: true,
            baseUrl: $resolvedBaseUrl,
        );
    }

    public function buildSearch(?string $title = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData
    {
        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);
        $path = Screens::pathFor('search', [], $pathPrefix);
        $isPublic = $this->guestAccess->allowsGuestReading();
        $search = $this->urls->normalizeSearch($path, $isPublic, $resolvedBaseUrl);

        if (! $isPublic) {
            return $this->seoBuilder->buildMeta($search->canonicalUrl, isPublic: false, baseUrl: $resolvedBaseUrl);
        }

        return $this->seoBuilder->buildMeta(
            canonicalUrlOrPath: $search->canonicalUrl,
            title: $title ?? 'Search',
            robots: $search->robots,
            siteName: $this->seoConfig->siteName(),
            twitterSite: $this->seoConfig->twitterSite(),
            isPublic: true,
            baseUrl: $resolvedBaseUrl,
        );
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    public function buildScreen(
        string $screenKey,
        array $parameters = [],
        ?string $title = null,
        ?string $description = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
    ): SeoMetaData {
        if ($screenKey === 'search') {
            return $this->buildSearch($title, $baseUrl, $pathPrefix);
        }

        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);
        $path = Screens::pathFor($screenKey, $parameters, $pathPrefix);

        if (! Screens::allowsGuest($screenKey)) {
            return $this->seoBuilder->buildMeta($path, isPublic: false, baseUrl: $resolvedBaseUrl);
        }

        $canonicalUrl = $this->urls->normalize($path, baseUrl: $resolvedBaseUrl);
        $pageSchema = $this->jsonLd->webPage($title ?? $screenKey, $canonicalUrl, $description, siteName: $this->seoConfig->siteName(), isPublic: true);

        return $this->seoBuilder->buildMeta(
            canonicalUrlOrPath: $canonicalUrl,
            title: $title,
            markdownOrDescription: $description,
            siteName: $this->seoConfig->siteName(),
            twitterSite: $this->seoConfig->twitterSite(),
            jsonLd: [$pageSchema],
            isPublic: true,
            baseUrl: $resolvedBaseUrl,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function breadcrumbs(string $label, string $path, ?string $baseUrl, ?string $pathPrefix): ?array
    {
        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);
        $indexUrl = $this->urls->normalize(Screens::pathFor('index', [], $pathPrefix), baseUrl: $resolvedBaseUrl);
        $itemUrl = $this->urls->normalize($path, baseUrl: $resolvedBaseUrl);

        return $this->jsonLd->breadcrumbList([
            new BreadcrumbItemData('Forum', $indexUrl),
            new BreadcrumbItemData($label, $itemUrl),
        ], isPublic: true);
    }

    private function resolveImageUrl(string $canonicalUrl, string $title, ?string $description, ?string $baseUrl, bool $generateImage): ?string
    {
        $fallback = $this->seoConfig->fallbackImageUrl();

        if (! $generateImage) {
            return $fallback;
        }

        $card = $this->seoBuilder->buildShareCard(
            canonicalUrlOrPath: $canonicalUrl,
            title: $title,
            markdownOrExcerpt: $description,
            brandName: $this->seoConfig->brandName(),
            theme: $this->seoConfig->theme(),
            accentColor: $this->seoConfig->accentColor(),
            isPublic: true,
            baseUrl: $baseUrl,
        );

        return $this->ogImages->generateForShareCard($card, true) ?? $fallback;
    }
}
