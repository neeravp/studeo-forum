<?php

declare(strict_types=1);

namespace Studeo\Forum\Support\Markdown;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

final class UnderlineTransformer
{
    private readonly UnderlineTokenizer $tokenizer;

    public function __construct(?UnderlineTokenizer $tokenizer = null)
    {
        $this->tokenizer = $tokenizer ?? new UnderlineTokenizer;
    }

    public function transformDocument(DocumentParsedEvent $event): void
    {
        $this->walkContainer($event->getDocument());
    }

    private function walkContainer(Node $container): void
    {
        if ($this->hasDirectTextChild($container)) {
            $this->transformInlineChildren($container);
        }

        foreach ($container->children() as $child) {
            $this->descendIfEligible($child);
        }
    }

    private function descendIfEligible(Node $child): void
    {
        if ($this->shouldSkipDescent($child)) {
            return;
        }

        $this->walkContainer($child);
    }

    private function shouldSkipDescent(Node $node): bool
    {
        return ! $node->hasChildren()
            || $node instanceof Underline
            || $node instanceof Code
            || $node instanceof FencedCode
            || $node instanceof IndentedCode
            || $node instanceof HtmlBlock
            || $node instanceof HtmlInline;
    }

    private function hasDirectTextChild(Node $container): bool
    {
        foreach ($container->children() as $child) {
            if ($child instanceof Text) {
                return true;
            }
        }

        return false;
    }

    private function transformInlineChildren(Node $container): void
    {
        /** @var list<Node> $children */
        $children = [];
        foreach ($container->children() as $child) {
            $children[] = $child;
        }

        $tokens = $this->tokenizer->tokenize($children);
        if (! $this->hasOpenerToken($tokens)) {
            return;
        }

        $container->replaceChildren($this->pairMarkerTokens($tokens));
    }

    /**
     * @param  list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>  $tokens
     */
    private function hasOpenerToken(array $tokens): bool
    {
        foreach ($tokens as $token) {
            if ($this->isOpener($token)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>  $tokens
     * @return list<Node>
     */
    private function pairMarkerTokens(array $tokens): array
    {
        $output = [];
        $count = count($tokens);
        $index = 0;

        while ($index < $count) {
            [$node, $nextIndex] = $this->consumeTokenAt($tokens, $index);
            $output[] = $node;
            $index = $nextIndex;
        }

        return $output;
    }

    /**
     * @param  list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>  $tokens
     * @return array{0: Node, 1: int}
     */
    private function consumeTokenAt(array $tokens, int $index): array
    {
        $token = $tokens[$index];
        if (! $this->isOpener($token)) {
            return [$this->tokenToNode($token), $index + 1];
        }

        $closerIndex = $this->findCloserIndex($tokens, $index);
        if ($closerIndex === null) {
            return [new Text('++'), $index + 1];
        }

        return [$this->wrapRange($tokens, $index + 1, $closerIndex - 1), $closerIndex + 1];
    }

    /**
     * @param  list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>  $tokens
     */
    private function findCloserIndex(array $tokens, int $openerIndex): ?int
    {
        $count = count($tokens);

        for ($i = $openerIndex + 1; $i < $count; $i++) {
            if ($this->isValidCloserAt($tokens[$i], $openerIndex, $i)) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param  array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}  $token
     */
    private function isValidCloserAt(array $token, int $openerIndex, int $candidateIndex): bool
    {
        return $this->isCloser($token) && $candidateIndex > $openerIndex + 1;
    }

    /**
     * @param  list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>  $tokens
     */
    private function wrapRange(array $tokens, int $start, int $end): Underline
    {
        $underline = new Underline('++');

        for ($i = $start; $i <= $end; $i++) {
            $underline->appendChild($this->tokenToNode($tokens[$i]));
        }

        return $underline;
    }

    /**
     * @param  array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}  $token
     */
    private function isOpener(array $token): bool
    {
        return $token['kind'] === 'marker' && $token['canOpen'];
    }

    /**
     * @param  array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}  $token
     */
    private function isCloser(array $token): bool
    {
        return $token['kind'] === 'marker' && $token['canClose'];
    }

    /**
     * @param  array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}  $token
     */
    private function tokenToNode(array $token): Node
    {
        return $token['kind'] === 'node' ? $token['node'] : new Text('++');
    }
}
