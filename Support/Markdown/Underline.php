<?php

declare(strict_types=1);

namespace Studeo\Forum\Support\Markdown;

use League\CommonMark\Node\Inline\AbstractInline;
use League\CommonMark\Node\Inline\DelimitedInterface;

final class Underline extends AbstractInline implements DelimitedInterface
{
    public function __construct(
        private readonly string $delimiter = '++',
    ) {
        parent::__construct();
    }

    public function getOpeningDelimiter(): string
    {
        return $this->delimiter;
    }

    public function getClosingDelimiter(): string
    {
        return $this->delimiter;
    }
}
