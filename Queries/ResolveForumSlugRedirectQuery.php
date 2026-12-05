<?php

declare(strict_types=1);

namespace Studeo\Forum\Queries;

use Illuminate\Database\Eloquent\Builder;
use Studeo\Forum\Data\ForumSlugRedirectData;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumSlugRedirect;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Screens;

/**
 * Resolve a retired entity slug to its current canonical target path for HTTP 301 redirection.
 */
final class ResolveForumSlugRedirectQuery
{
    public function __invoke(
        ForumSlugEntityType|string $entityType,
        string $oldSlug,
        bool $onlyPublic = true,
    ): ?ForumSlugRedirectData {
        $resolvedType = $this->resolveEntityType($entityType);

        if ($this->isInvalidLookup($resolvedType, $oldSlug)) {
            return null;
        }

        /** @var ForumSlugEntityType $resolvedType */
        $redirect = $this->findRedirect($resolvedType, $oldSlug);

        if ($redirect === null) {
            return null;
        }

        return $this->buildRedirectData($resolvedType, $redirect, $oldSlug, $onlyPublic);
    }

    private function resolveEntityType(ForumSlugEntityType|string $entityType): ?ForumSlugEntityType
    {
        if ($entityType instanceof ForumSlugEntityType) {
            return $entityType;
        }

        return ForumSlugEntityType::tryFrom(trim($entityType));
    }

    private function isInvalidLookup(?ForumSlugEntityType $entityType, string $oldSlug): bool
    {
        return $entityType === null || trim($oldSlug) === '';
    }

    private function findRedirect(ForumSlugEntityType $entityType, string $oldSlug): ?ForumSlugRedirect
    {
        return ForumSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->where('old_slug', $oldSlug)
            ->first();
    }

    private function buildRedirectData(
        ForumSlugEntityType $entityType,
        ForumSlugRedirect $redirect,
        string $oldSlug,
        bool $onlyPublic,
    ): ?ForumSlugRedirectData {
        $currentSlug = $this->resolveCurrentSlug($entityType, $redirect->entity_id, $onlyPublic);

        if ($this->isUnresolvableTarget($currentSlug, $oldSlug)) {
            return null;
        }

        /** @var string $currentSlug */
        return new ForumSlugRedirectData(
            entity_type: $entityType,
            entity_id: $redirect->entity_id,
            old_slug: $oldSlug,
            current_slug: $currentSlug,
            target_path: $this->targetPath($entityType, $currentSlug),
        );
    }

    private function resolveCurrentSlug(ForumSlugEntityType $entityType, int $entityId, bool $onlyPublic): ?string
    {
        return match ($entityType) {
            ForumSlugEntityType::Channel => $this->resolveChannelSlug($entityId, $onlyPublic),
            ForumSlugEntityType::Tag => $this->resolveTagSlug($entityId),
            ForumSlugEntityType::Thread => $this->resolveThreadSlug($entityId, $onlyPublic),
        };
    }

    private function resolveChannelSlug(int $channelId, bool $onlyPublic): ?string
    {
        return ForumChannel::query()
            ->when($onlyPublic, static fn (Builder $query): Builder => $query->enabled())
            ->whereKey($channelId)
            ->first(['slug'])
            ?->slug;
    }

    private function resolveTagSlug(int $tagId): ?string
    {
        return ForumTag::query()
            ->whereKey($tagId)
            ->first(['slug'])
            ?->slug;
    }

    private function resolveThreadSlug(int $threadId, bool $onlyPublic): ?string
    {
        return ForumThread::query()
            ->when($onlyPublic, static fn (Builder $query): Builder => $query->publiclyVisible())
            ->whereKey($threadId)
            ->first(['slug'])
            ?->slug;
    }

    private function isUnresolvableTarget(?string $currentSlug, string $oldSlug): bool
    {
        return $currentSlug === null || trim($currentSlug) === '' || $currentSlug === $oldSlug;
    }

    private function targetPath(ForumSlugEntityType $entityType, string $currentSlug): string
    {
        return match ($entityType) {
            ForumSlugEntityType::Channel => Screens::pathFor('channel', ['channel' => $currentSlug]),
            ForumSlugEntityType::Tag => Screens::pathFor('tag', ['tag' => $currentSlug]),
            ForumSlugEntityType::Thread => Screens::pathFor('thread.show', ['thread' => $currentSlug]),
        };
    }
}
