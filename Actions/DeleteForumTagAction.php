<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Events\ForumTagDeleted;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Services\ForumSlugRedirectService;

final class DeleteForumTagAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumSlugRedirectService $slugRedirects,
    ) {}

    /**
     * Delete a forum tag and detach thread associations.
     */
    public function __invoke(ForumTag $tag, string $actorId): bool
    {
        $this->authorize($actorId, $tag);

        return DB::transaction(function () use ($tag, $actorId): bool {
            $tagId = $tag->id;
            $slug = $tag->slug;
            $deleted = (bool) $tag->delete();
            $this->cleanupSlugRedirects($tagId, $deleted);
            $this->dispatchDeletedEvent($tagId, $slug, $actorId, $deleted);

            return $deleted;
        });
    }

    private function authorize(string $actorId, ForumTag $tag): void
    {
        $context = new ForumAuthorizationContext($actorId, ForumAbility::TagDelete, $tag->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete forum tags.');
        }
    }

    private function cleanupSlugRedirects(int $tagId, bool $deleted): void
    {
        if (! $deleted) {
            return;
        }

        $this->slugRedirects->forgetForEntity(ForumSlugEntityType::Tag, $tagId);
    }

    private function dispatchDeletedEvent(int $tagId, string $slug, string $actorId, bool $deleted): void
    {
        if (! $deleted) {
            return;
        }

        DB::afterCommit(fn () => $this->events->dispatch(new ForumTagDeleted(
            tagId: $tagId,
            slug: $slug,
            actorId: $actorId,
        )));
    }
}
