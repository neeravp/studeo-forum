<?php

declare(strict_types=1);

namespace Studeo\Forum\Support\Markdown;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use Stringable;

final class UnderlineRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): Stringable
    {
        Underline::assertInstanceOf($node);

        return new HtmlElement('u', [], $childRenderer->renderNodes($node->children()));
    }
}
