<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Studeo\Forum\Data\ForumSlugRedirectData;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Screens;
use Studeo\Forum\Support\ForumSeoConfig;
use Studeo\Seo\Data\SeoMetaData;
use Studeo\Seo\Data\ShareCardData;
use Studeo\Seo\Services\CanonicalUrlNormalizer;
use Studeo\Seo\Services\JsonLdSerializer;

final class ForumSeoService
{
    public function __construct(
        private readonly ForumGuestAccessService $guestAccess,
        private readonly ForumSeoConfig $seoConfig,
        private readonly ForumThreadSeoBuilder $threadSeo,
        private readonly ForumThreadShareCardBuilder $shareCards,
        private readonly ForumListingSeoBuilder $listings,
        private readonly CanonicalUrlNormalizer $urls,
        private readonly JsonLdSerializer $serializer,
    ) {}

    public function forThread(ForumThread $thread, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData
    {
        return $this->threadSeo->build($thread, $baseUrl, $pathPrefix, $generateImage);
    }

    public function forThreadShareCard(
        ForumThread $thread,
        ?int $answerId = null,
        ?int $commentId = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): ShareCardData {
        return $this->shareCards->build($thread, $answerId, $commentId, $baseUrl, $pathPrefix, $generateImage);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forIndex(
        array $query = [],
        ?string $title = null,
        ?string $description = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        return $this->listings->buildListing(
            Screens::pathFor('index', [], $pathPrefix), $query, 'latest', 'sort',
            $title ?? ($this->seoConfig->siteName() ?? 'Forum'), $description,
            $this->guestAccess->allowsGuestReading(), $baseUrl, [], $generateImage,
        );
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forChannel(
        ForumChannel $channel,
        array $query = [],
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        $path = Screens::pathFor('channel', ['channel' => $channel->slug], $pathPrefix);

        return $this->listings->buildListing(
            $path, $query, 'latest', 'sort', $channel->name, $channel->description,
            $this->allowsChannelDisplay($channel), $baseUrl,
            [$this->listings->breadcrumbs($channel->name, $path, $baseUrl, $pathPrefix)], $generateImage,
        );
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forTag(
        ForumTag $tag,
        array $query = [],
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        $path = Screens::pathFor('tag', ['tag' => $tag->slug], $pathPrefix);

        return $this->listings->buildListing(
            $path, $query, 'latest', 'sort', $tag->name, null,
            $this->guestAccess->allowsGuestReading(), $baseUrl,
            [$this->listings->breadcrumbs($tag->name, $path, $baseUrl, $pathPrefix)], $generateImage,
        );
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forLeaderboard(
        array $query = [],
        ?string $title = null,
        ?string $description = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        return $this->listings->buildListing(
            Screens::pathFor('leaderboard', [], $pathPrefix), $query, 'all_time', 'period',
            $title ?? 'Leaderboard', $description, $this->guestAccess->allowsGuestReading(),
            $baseUrl, [], $generateImage,
        );
    }

    public function forSearch(?string $title = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData
    {
        return $this->listings->buildSearch($title, $baseUrl, $pathPrefix);
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    public function forScreen(
        string $screenKey,
        array $parameters = [],
        ?string $title = null,
        ?string $description = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
    ): SeoMetaData {
        return $this->listings->buildScreen($screenKey, $parameters, $title, $description, $baseUrl, $pathPrefix);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function canonicalThreadUrl(ForumThread|string $threadOrSlug, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null): string
    {
        return $this->urls->normalize($this->threadPath($threadOrSlug, $pathPrefix), $query, $this->seoConfig->baseUrl($baseUrl), extraStripParams: ['answer_sort']);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function threadShareUrl(
        ForumThread|string $threadOrSlug,
        ?int $answerId = null,
        ?int $commentId = null,
        array $query = [],
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
    ): string {
        $fragment = $answerId !== null ? "answer-{$answerId}" : ($commentId !== null ? "comment-{$commentId}" : null);

        return $this->urls->normalizeShareUrl($this->threadPath($threadOrSlug, $pathPrefix), $fragment, $query, $this->seoConfig->baseUrl($baseUrl), extraStripParams: ['answer_sort']);
    }

    public function canonicalUrlForRedirect(ForumSlugRedirectData $redirect, ?string $baseUrl = null, ?string $pathPrefix = null): string
    {
        $path = Screens::pathFor($this->screenKeyForEntity($redirect), [$redirect->entity_type->value => $redirect->current_slug], $pathPrefix);

        return $this->urls->normalize($path, baseUrl: $this->seoConfig->baseUrl($baseUrl));
    }

    public function serializeJsonLd(SeoMetaData $meta): ?string
    {
        return $this->serializer->encodeGraph($meta->jsonLd, $meta->isPublic);
    }

    private function allowsChannelDisplay(ForumChannel $channel): bool
    {
        return $this->guestAccess->allowsGuestReading() && (bool) ($channel->is_enabled ?? true);
    }

    private function threadPath(ForumThread|string $threadOrSlug, ?string $pathPrefix): string
    {
        $slug = $threadOrSlug instanceof ForumThread ? $threadOrSlug->slug : $threadOrSlug;

        return Screens::pathFor('thread.show', ['thread' => $slug], $pathPrefix);
    }

    private function screenKeyForEntity(ForumSlugRedirectData $redirect): string
    {
        return match ($redirect->entity_type->value) {
            'channel' => 'channel',
            'tag' => 'tag',
            default => 'thread.show',
        };
    }
}
