<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Illuminate\Support\Collection;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Screens;
use Studeo\Forum\Support\ForumSeoConfig;
use Studeo\Seo\Data\BreadcrumbItemData;
use Studeo\Seo\Data\QaAnswerData;
use Studeo\Seo\Data\SeoMetaData;
use Studeo\Seo\Enums\RobotsDirective;
use Studeo\Seo\Services\CanonicalUrlNormalizer;
use Studeo\Seo\Services\ExcerptGenerator;
use Studeo\Seo\Services\JsonLdBuilder;
use Studeo\Seo\Services\SeoMetadataBuilder;

final class ForumThreadSeoBuilder
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumSeoConfig $seoConfig,
        private readonly ForumThreadShareCardBuilder $shareCards,
        private readonly CanonicalUrlNormalizer $urls,
        private readonly ExcerptGenerator $excerpts,
        private readonly JsonLdBuilder $jsonLd,
        private readonly SeoMetadataBuilder $seoBuilder,
    ) {}

    public function build(
        ForumThread $thread,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        $path = Screens::pathFor('thread.show', ['thread' => $thread->slug], $pathPrefix);
        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);

        if (! $this->shareCards->isThreadPublic($thread)) {
            return $this->seoBuilder->buildMeta($path, isPublic: false, baseUrl: $resolvedBaseUrl, extraStripParams: ['answer_sort']);
        }

        $thread->loadMissing(['channel', 'tags', 'post', 'answers']);
        $post = $thread->post;

        if ($post === null) {
            return $this->seoBuilder->buildMeta($path, isPublic: false, baseUrl: $resolvedBaseUrl, extraStripParams: ['answer_sort']);
        }

        return $this->buildPublicMeta($thread, $post, $path, $baseUrl, $pathPrefix, $resolvedBaseUrl, $generateImage);
    }

    private function buildPublicMeta(
        ForumThread $thread,
        ForumPost $post,
        string $path,
        ?string $baseUrl,
        ?string $pathPrefix,
        ?string $resolvedBaseUrl,
        bool $generateImage,
    ): SeoMetaData {
        $activeAnswers = $thread->answers->filter(static fn (ForumAnswer $answer): bool => $answer->isActive())->values();
        $authors = $this->resolveThreadAuthors($post, $activeAnswers);
        $shareCard = $this->shareCards->build($thread, baseUrl: $baseUrl, pathPrefix: $pathPrefix, generateImage: $generateImage, resolvedAuthors: $authors);
        $schemas = [
            $this->buildQaSchema($thread, $post, $activeAnswers, $authors, $shareCard->canonicalUrl),
            $this->buildBreadcrumbs($thread, $shareCard->canonicalUrl, $resolvedBaseUrl, $pathPrefix),
        ];

        return $this->seoBuilder->buildMeta(
            canonicalUrlOrPath: $path,
            title: $thread->title,
            markdownOrDescription: $post->body,
            robots: RobotsDirective::IndexFollow,
            openGraphType: 'article',
            siteName: $this->seoConfig->siteName(),
            imageUrl: $shareCard->imageUrl,
            imageAlt: $thread->title,
            publishedTime: $thread->created_at,
            modifiedTime: $post->updated_at ?? $thread->updated_at,
            tags: $this->tagNames($thread),
            twitterSite: $this->seoConfig->twitterSite(),
            twitterCreator: $this->twitterCreatorHandle($authors[$post->author_id] ?? null),
            jsonLd: $schemas,
            shareCard: $shareCard,
            isPublic: true,
            baseUrl: $resolvedBaseUrl,
            extraStripParams: ['answer_sort'],
        );
    }

    /**
     * @param  Collection<int, ForumAnswer>  $answers
     * @return array<string, ForumAuthorData>
     */
    private function resolveThreadAuthors(ForumPost $post, Collection $answers): array
    {
        $ids = array_values(array_unique([$post->author_id, ...$answers->pluck('author_id')->all()]));

        return $this->authors->resolveAuthors($ids);
    }

    /**
     * @param  Collection<int, ForumAnswer>  $answers
     * @param  array<string, ForumAuthorData>  $authors
     * @return array<string, mixed>|null
     */
    private function buildQaSchema(
        ForumThread $thread,
        ForumPost $post,
        Collection $answers,
        array $authors,
        string $canonicalUrl,
    ): ?array {
        return $this->jsonLd->qaPage(
            questionName: $thread->title,
            questionText: $this->excerpts->toPlainText($post->body),
            url: $canonicalUrl,
            author: $this->shareCards->toSeoAuthor($authors[$post->author_id] ?? null),
            acceptedAnswer: $this->acceptedAnswerNode($thread, $answers, $authors, $canonicalUrl),
            suggestedAnswers: $this->suggestedAnswerNodes($thread, $answers, $authors, $canonicalUrl),
            answerCount: $answers->count(),
            upvoteCount: (int) ($post->likes_count ?? 0),
            dateCreated: $post->created_at ?? $thread->created_at,
            dateModified: $post->updated_at ?? $thread->updated_at,
            isPublic: true,
        );
    }

    /**
     * @param  Collection<int, ForumAnswer>  $answers
     * @param  array<string, ForumAuthorData>  $authors
     */
    private function acceptedAnswerNode(ForumThread $thread, Collection $answers, array $authors, string $canonicalUrl): ?QaAnswerData
    {
        if ($thread->best_answer_id === null) {
            return null;
        }

        $best = $answers->firstWhere('id', $thread->best_answer_id);

        return $best instanceof ForumAnswer ? $this->toQaAnswerData($best, $authors, $canonicalUrl) : null;
    }

    /**
     * @param  Collection<int, ForumAnswer>  $answers
     * @param  array<string, ForumAuthorData>  $authors
     * @return list<QaAnswerData>
     */
    private function suggestedAnswerNodes(ForumThread $thread, Collection $answers, array $authors, string $canonicalUrl): array
    {
        $suggested = $answers->filter(static fn (ForumAnswer $answer): bool => $answer->id !== $thread->best_answer_id)->values();

        return array_values($suggested->map(fn (ForumAnswer $answer): QaAnswerData => $this->toQaAnswerData($answer, $authors, $canonicalUrl))->all());
    }

    /**
     * @return list<string>
     */
    private function tagNames(ForumThread $thread): array
    {
        return array_values(array_map('strval', $thread->tags->pluck('name')->all()));
    }

    /**
     * @param  array<string, ForumAuthorData>  $authors
     */
    private function toQaAnswerData(ForumAnswer $answer, array $authors, string $canonicalUrl): QaAnswerData
    {
        return new QaAnswerData(
            $this->excerpts->toPlainText($answer->body), (int) ($answer->likes_count ?? 0), $canonicalUrl.'#answer-'.$answer->id,
            $this->shareCards->toSeoAuthor($authors[$answer->author_id] ?? null), $answer->created_at, $answer->updated_at,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildBreadcrumbs(ForumThread $thread, string $canonicalUrl, ?string $baseUrl, ?string $pathPrefix): ?array
    {
        $indexUrl = $this->urls->normalize(Screens::pathFor('index', [], $pathPrefix), baseUrl: $baseUrl);
        $channelUrl = $this->urls->normalize(Screens::pathFor('channel', ['channel' => $thread->channel->slug], $pathPrefix), baseUrl: $baseUrl);

        return $this->jsonLd->breadcrumbList([
            new BreadcrumbItemData('Forum', $indexUrl),
            new BreadcrumbItemData($thread->channel->name, $channelUrl),
            new BreadcrumbItemData($thread->title, $canonicalUrl),
        ], isPublic: true);
    }

    private function twitterCreatorHandle(?ForumAuthorData $author): ?string
    {
        $username = $author?->username;

        if ($username === null) {
            return null;
        }

        $trimmed = ltrim(trim($username), '@');

        return $trimmed === '' ? null : '@'.$trimmed;
    }
}
