<?php

declare(strict_types=1);

namespace Studeo\Forum\Contracts;

interface ForumReactableContract
{
    public function getId(): int;

    public function getAuthorId(): string;

    public function incrementLikes(): void;

    public function decrementLikes(): void;

    public function incrementDislikes(): void;

    public function decrementDislikes(): void;

    public function incrementBookmarks(): void;

    public function decrementBookmarks(): void;
}
