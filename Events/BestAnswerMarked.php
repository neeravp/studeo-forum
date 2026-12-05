<?php

declare(strict_types=1);

namespace Studeo\Forum\Events;

final readonly class BestAnswerMarked
{
    public function __construct(
        public int $threadId,
        public int $answerId,
        public ?int $previousAnswerId,
        public string $actorId,
    ) {}
}
