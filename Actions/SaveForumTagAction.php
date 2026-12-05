<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\Events\ForumTagSaved;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Services\ForumSlugRedirectService;
use Studeo\Forum\Support\Slugs;

final class SaveForumTagAction
{
    public function __construct(
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumSlugRedirectService $slugRedirects,
    ) {}

    /**
     * Create or update a forum tag.
     */
    public function __invoke(ForumTagInput $data, string $actorId, ?ForumTag $tag = null): ForumTag
    {
        $this->authorize($actorId, $tag);

        return DB::transaction(function () use ($data, $actorId, $tag): ForumTag {
            $isCreated = $tag === null;
            $target = $this->resolveTagInstance($tag);
            $previousSlug = $isCreated ? null : $target->slug;
            $this->fillTagAttributes($target, $data);
            $target->save();
            $this->slugRedirects->recordSlugChange(ForumSlugEntityType::Tag, $target->id, $previousSlug, $target->slug);
            $this->dispatchSavedEvent($target, $actorId, $isCreated);

            return $target;
        });
    }

    private function authorize(string $actorId, ?ForumTag $tag): void
    {
        $ability = $tag === null ? ForumAbility::TagCreate : ForumAbility::TagUpdate;
        $context = new ForumAuthorizationContext($actorId, $ability, $tag?->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to save forum tags.');
        }
    }

    private function resolveTagInstance(?ForumTag $tag): ForumTag
    {
        return $tag ?? new ForumTag;
    }

    private function fillTagAttributes(ForumTag $tag, ForumTagInput $data): void
    {
        $slug = $this->resolveTagSlug($tag, $data);

        $tag->fill([
            'name' => $data->name,
            'slug' => $slug,
        ]);
    }

    private function resolveTagSlug(ForumTag $tag, ForumTagInput $data): string
    {
        return Slugs::normalize($data->slug, $tag->slug, $data->name, 'tag');
    }

    private function dispatchSavedEvent(ForumTag $tag, string $actorId, bool $isCreated): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumTagSaved(
            tagId: $tag->id,
            slug: $tag->slug,
            actorId: $actorId,
            isCreated: $isCreated,
        )));
    }
}
