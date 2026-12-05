<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Illuminate\Contracts\Config\Repository;

final class ForumGuestAccessService
{
    public function __construct(
        private readonly Repository $config,
    ) {}

    public function allowsGuestReading(): bool
    {
        return (bool) $this->config->get('forum.guest_access.allow_reading', true);
    }

    public function allowsGuestVoting(): bool
    {
        return false;
    }

    public function allowsGuestPosting(): bool
    {
        return false;
    }

    public function canRead(?string $actorId): bool
    {
        return $this->hasAuthenticatedActor($actorId) || $this->allowsGuestReading();
    }

    public function canVote(?string $actorId): bool
    {
        return $this->hasAuthenticatedActor($actorId);
    }

    public function canBookmark(?string $actorId): bool
    {
        return $this->hasAuthenticatedActor($actorId);
    }

    public function canPost(?string $actorId): bool
    {
        return $this->hasAuthenticatedActor($actorId);
    }

    public function canInteract(?string $actorId): bool
    {
        return $this->hasAuthenticatedActor($actorId);
    }

    private function hasAuthenticatedActor(?string $actorId): bool
    {
        return $actorId !== null && trim($actorId) !== '';
    }
}
