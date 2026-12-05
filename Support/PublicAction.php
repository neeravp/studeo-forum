<?php

declare(strict_types=1);

namespace Studeo\Forum\Support;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class PublicAction
{
    public function __construct(public string $reason = '') {}
}
