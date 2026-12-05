<?php

declare(strict_types=1);

namespace Studeo\Forum\Support\Markdown;

use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

final class UnderlineTokenizer
{
    private const string DELIMITER_PATTERN = '/(?<!\+)\+\+(?!\+)/';

    /**
     * @param  list<Node>  $children
     * @return list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>
     */
    public function tokenize(array $children): array
    {
        $tokens = [];
        $count = count($children);

        for ($i = 0; $i < $count; $i++) {
            $prev = $children[$i - 1] ?? null;
            $next = $children[$i + 1] ?? null;
            $tokens = [...$tokens, ...$this->tokenizeChild($children[$i], $prev, $next)];
        }

        return $tokens;
    }

    /**
     * @return list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>
     */
    private function tokenizeChild(Node $child, ?Node $prevSibling, ?Node $nextSibling): array
    {
        if (! $child instanceof Text) {
            return [['kind' => 'node', 'node' => $child]];
        }

        $literal = $child->getLiteral();
        if (! str_contains($literal, '++')) {
            return [['kind' => 'node', 'node' => $child]];
        }

        return $this->splitTextLiteral($literal, $prevSibling, $nextSibling);
    }

    /**
     * @return list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>
     */
    private function splitTextLiteral(string $literal, ?Node $prevSibling, ?Node $nextSibling): array
    {
        $matches = $this->matchDoublePluses($literal);
        if ($matches === []) {
            return [['kind' => 'node', 'node' => new Text($literal)]];
        }

        $tokens = [];
        $cursor = 0;

        foreach ($matches as [$marker, $offset]) {
            $this->appendTextSlice($tokens, $literal, $cursor, $offset - $cursor);
            $tokens[] = $this->buildMarkerToken($literal, $offset, $prevSibling, $nextSibling);
            $cursor = $offset + 2;
        }

        $this->appendTextSlice($tokens, $literal, $cursor, strlen($literal) - $cursor);

        return $tokens;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function matchDoublePluses(string $literal): array
    {
        if (preg_match_all(self::DELIMITER_PATTERN, $literal, $matches, PREG_OFFSET_CAPTURE) <= 0) {
            return [];
        }

        return $matches[0];
    }

    /**
     * @param  list<array{kind: 'node', node: Node}|array{kind: 'marker', canOpen: bool, canClose: bool}>  $tokens
     */
    private function appendTextSlice(array &$tokens, string $literal, int $start, int $length): void
    {
        if ($length > 0) {
            $tokens[] = ['kind' => 'node', 'node' => new Text(substr($literal, $start, $length))];
        }
    }

    /**
     * @return array{kind: 'marker', canOpen: bool, canClose: bool}
     */
    private function buildMarkerToken(string $literal, int $offset, ?Node $prevSibling, ?Node $nextSibling): array
    {
        [$prevNonWs, $prevAlnum] = $this->inspectBefore($literal, $offset, $prevSibling);
        [$nextNonWs, $nextAlnum] = $this->inspectAfter($literal, $offset + 2, $nextSibling);

        return [
            'kind' => 'marker',
            'canOpen' => $this->canOpenDelimiter($nextNonWs, $prevAlnum),
            'canClose' => $this->canCloseDelimiter($prevNonWs, $nextAlnum),
        ];
    }

    /**
     * @return array{0: bool, 1: bool}
     */
    private function inspectBefore(string $literal, int $offset, ?Node $prevSibling): array
    {
        if ($offset > 0) {
            $char = mb_substr(substr($literal, 0, $offset), -1, 1, 'UTF-8');

            return [$this->isNonWhitespace($char), $this->isAlnum($char)];
        }

        return [$this->isSolidSibling($prevSibling), false];
    }

    /**
     * @return array{0: bool, 1: bool}
     */
    private function inspectAfter(string $literal, int $afterOffset, ?Node $nextSibling): array
    {
        if ($afterOffset < strlen($literal)) {
            $char = mb_substr(substr($literal, $afterOffset), 0, 1, 'UTF-8');

            return [$this->isNonWhitespace($char), $this->isAlnum($char)];
        }

        return [$this->isSolidSibling($nextSibling), false];
    }

    private function isSolidSibling(?Node $sibling): bool
    {
        return $sibling !== null && ! $sibling instanceof Newline;
    }

    private function isNonWhitespace(string $char): bool
    {
        return $char !== '' && preg_match('/\s/u', $char) !== 1;
    }

    private function isAlnum(string $char): bool
    {
        return $char !== '' && preg_match('/[\p{L}\p{N}]/u', $char) === 1;
    }

    private function canOpenDelimiter(bool $nextNonWs, bool $prevAlnum): bool
    {
        return $nextNonWs && ! $prevAlnum;
    }

    private function canCloseDelimiter(bool $prevNonWs, bool $nextAlnum): bool
    {
        return $prevNonWs && ! $nextAlnum;
    }
}
