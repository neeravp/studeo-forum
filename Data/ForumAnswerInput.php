<?php

declare(strict_types=1);

namespace Studeo\Forum\Data;

use Studeo\Forum\Support\InputData;

final readonly class ForumAnswerInput extends InputData
{
    protected function __construct(
        public int $thread_id,
        public string $author_id,
        public string $body,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            thread_id: (int) ($payload['thread_id'] ?? 0),
            author_id: (string) ($payload['author_id'] ?? ''),
            body: (string) ($payload['body'] ?? ''),
        );
    }
}
