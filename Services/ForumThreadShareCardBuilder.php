<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use InvalidArgumentException;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Screens;
use Studeo\Forum\Support\ForumSeoConfig;
use Studeo\Seo\Data\AuthorData;
use Studeo\Seo\Data\ShareCardData;
use Studeo\Seo\Services\OgImageGenerator;
use Studeo\Seo\Services\SeoMetadataBuilder;

final class ForumThreadShareCardBuilder
{
    public function __construct(
        private readonly ForumAuthorContract $authors,
        private readonly ForumGuestAccessService $guestAccess,
        private readonly ForumSeoConfig $seoConfig,
        private readonly SeoMetadataBuilder $seoBuilder,
        private readonly OgImageGenerator $ogImages,
    ) {}

    public function isThreadPublic(ForumThread $thread): bool
    {
        if (! $this->allowsPublicThreadDisplay($thread)) {
            return false;
        }

        $thread->loadMissing(['channel', 'post']);

        return $this->hasPublicChannelAndPost($thread);
    }

    /**
     * @param  array<string, ForumAuthorData>|null  $resolvedAuthors
     */
    public function build(
        ForumThread $thread,
        ?int $answerId = null,
        ?int $commentId = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
        ?array $resolvedAuthors = null,
    ): ShareCardData {
        if ($this->hasBothTargets($answerId, $commentId)) {
            throw new InvalidArgumentException('Share card cannot target both an answer and a comment.');
        }

        $path = Screens::pathFor('thread.show', ['thread' => $thread->slug], $pathPrefix);
        $fragment = $answerId !== null ? "answer-{$answerId}" : ($commentId !== null ? "comment-{$commentId}" : null);
        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);
        $target = $this->resolveTargetContent($thread, $answerId, $commentId);

        if ($target === null) {
            return $this->seoBuilder->buildShareCard($path, $fragment, isPublic: false, baseUrl: $resolvedBaseUrl, extraStripParams: ['answer_sort']);
        }

        return $this->buildPublicCard($thread, $target, $path, $fragment, $resolvedBaseUrl, $generateImage, $resolvedAuthors);
    }

    public function toSeoAuthor(?ForumAuthorData $author): ?AuthorData
    {
        return $author === null ? null : new AuthorData(name: $author->name, handle: $author->username);
    }

    private function allowsPublicThreadDisplay(ForumThread $thread): bool
    {
        return $this->guestAccess->allowsGuestReading() && (bool) ($thread->is_enabled ?? true);
    }

    private function hasPublicChannelAndPost(ForumThread $thread): bool
    {
        return (bool) ($thread->channel->is_enabled ?? true) && $thread->post !== null && $thread->post->isActive();
    }

    private function hasBothTargets(?int $answerId, ?int $commentId): bool
    {
        return $answerId !== null && $commentId !== null;
    }

    /**
     * @return array{body: string, author_id: string}|null
     */
    private function resolveTargetContent(ForumThread $thread, ?int $answerId, ?int $commentId): ?array
    {
        if (! $this->isThreadPublic($thread)) {
            return null;
        }

        $thread->loadMissing(['channel', 'tags', 'post']);
        $post = $thread->post;

        return $post === null ? null : $this->selectTargetContent($thread, $post, $answerId, $commentId);
    }

    /**
     * @return array{body: string, author_id: string}|null
     */
    private function selectTargetContent(ForumThread $thread, ForumPost $post, ?int $answerId, ?int $commentId): ?array
    {
        if ($answerId !== null) {
            return $this->findActiveAnswerTarget($thread->id, $answerId);
        }

        if ($commentId !== null) {
            return $this->findActiveCommentTarget($post->id, $commentId);
        }

        return ['body' => $post->body, 'author_id' => $post->author_id];
    }

    /**
     * @return array{body: string, author_id: string}|null
     */
    private function findActiveAnswerTarget(int $threadId, int $answerId): ?array
    {
        $answer = ForumAnswer::query()->where('thread_id', $threadId)->whereKey($answerId)->active()->first();

        return $answer === null ? null : ['body' => $answer->body, 'author_id' => $answer->author_id];
    }

    /**
     * @return array{body: string, author_id: string}|null
     */
    private function findActiveCommentTarget(int $postId, int $commentId): ?array
    {
        $comment = ForumComment::query()->where('post_id', $postId)->whereKey($commentId)->active()->with('answer')->first();

        if ($comment === null) {
            return null;
        }

        if ($this->hasInactiveParentAnswer($comment->answer)) {
            return null;
        }

        return ['body' => $comment->body, 'author_id' => $comment->author_id];
    }

    private function hasInactiveParentAnswer(?ForumAnswer $answer): bool
    {
        return $answer !== null && ! $answer->isActive();
    }

    /**
     * @param  array{body: string, author_id: string}  $target
     * @param  array<string, ForumAuthorData>|null  $resolvedAuthors
     */
    private function buildPublicCard(
        ForumThread $thread,
        array $target,
        string $path,
        ?string $fragment,
        ?string $baseUrl,
        bool $generateImage,
        ?array $resolvedAuthors,
    ): ShareCardData {
        /** @var ForumPost $post */
        $post = $thread->post;
        $author = $resolvedAuthors !== null
            ? ($resolvedAuthors[$target['author_id']] ?? null)
            : ($this->authors->resolveAuthors([$target['author_id']])[$target['author_id']] ?? null);
        $card = $this->assemblePublicCard($thread, $post, $target['body'], $author, $path, $fragment, $baseUrl);

        if (! $generateImage) {
            return $card;
        }

        $generatedUrl = $this->ogImages->generateForShareCard($card, true);

        return $generatedUrl !== null ? $this->withImageUrl($card, $generatedUrl) : $card;
    }

    private function assemblePublicCard(
        ForumThread $thread,
        ForumPost $post,
        string $markdown,
        ?ForumAuthorData $author,
        string $path,
        ?string $fragment,
        ?string $baseUrl,
    ): ShareCardData {
        $stats = ['answers' => (int) ($thread->answers_count ?? 0), 'likes' => (int) ($post->likes_count ?? 0), 'views' => (int) ($thread->views_count ?? 0)];
        $tags = array_values(array_map('strval', $thread->tags->pluck('name')->all()));

        return $this->seoBuilder->buildShareCard(
            $path, $fragment, $thread->title, $markdown, null, $thread->channel->name, $this->toSeoAuthor($author),
            $tags, $stats, $this->seoConfig->fallbackImageUrl(), $thread->title,
            $this->seoConfig->brandName(), $this->seoConfig->theme(), $this->seoConfig->accentColor(),
            true, true, $baseUrl, null, ['answer_sort'],
        );
    }

    private function withImageUrl(ShareCardData $card, string $imageUrl): ShareCardData
    {
        return new ShareCardData(
            $card->canonicalUrl, $card->shareUrl, $card->title, $card->excerpt, $card->eyebrow,
            $card->author, $card->tags, $card->stats, $imageUrl, $card->imageAlt, $card->imagePayload, $card->isPublic,
        );
    }
}
