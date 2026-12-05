<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkProcessor;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\InlinesOnly\InlinesOnlyExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Node;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Support\Markdown\UnderlineExtension;

final class CommonMarkForumMarkdownRenderer implements ForumMarkdownRenderer
{
    private const int MAX_NESTING_LEVEL = 20;

    private const string EXTERNAL_LINK_REL = 'nofollow ugc noopener noreferrer';

    private readonly MarkdownConverter $fullConverter;

    private readonly MarkdownConverter $inlineConverter;

    public function __construct()
    {
        $this->fullConverter = $this->buildFullConverter();
        $this->inlineConverter = $this->buildInlineConverter();
    }

    public function render(string $markdown): string
    {
        return $this->convert($this->fullConverter, $markdown);
    }

    public function renderInline(string $markdown): string
    {
        return $this->convert($this->inlineConverter, $markdown);
    }

    private function convert(MarkdownConverter $converter, string $markdown): string
    {
        if ($markdown === '') {
            return '';
        }

        return trim($converter->convert($markdown)->getContent());
    }

    private function buildFullConverter(): MarkdownConverter
    {
        return new MarkdownConverter($this->buildEnvironment([
            new CommonMarkCoreExtension,
            new GithubFlavoredMarkdownExtension,
            new UnderlineExtension,
            new ExternalLinkExtension,
        ]));
    }

    private function buildInlineConverter(): MarkdownConverter
    {
        return new MarkdownConverter($this->buildEnvironment([
            new InlinesOnlyExtension,
            new StrikethroughExtension,
            new AutolinkExtension,
            new UnderlineExtension,
            new ExternalLinkExtension,
        ]));
    }

    /**
     * @param  list<ExtensionInterface>  $extensions
     */
    private function buildEnvironment(array $extensions): Environment
    {
        $environment = new Environment($this->baseConfiguration());

        foreach ($extensions as $extension) {
            $environment->addExtension($extension);
        }

        $this->attachExternalLinkHandling($environment);

        return $environment;
    }

    /**
     * @return array<string, mixed>
     */
    private function baseConfiguration(): array
    {
        return [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => self::MAX_NESTING_LEVEL,
            'external_link' => [
                'internal_hosts' => [],
                'open_in_new_window' => false,
                'nofollow' => ExternalLinkProcessor::APPLY_EXTERNAL,
                'noopener' => ExternalLinkProcessor::APPLY_EXTERNAL,
                'noreferrer' => ExternalLinkProcessor::APPLY_EXTERNAL,
            ],
        ];
    }

    private function attachExternalLinkHandling(Environment $environment): void
    {
        $environment->addEventListener(
            DocumentParsedEvent::class,
            fn (DocumentParsedEvent $event): null => $this->applyExternalLinkRel($event),
            -60,
        );
    }

    private function applyExternalLinkRel(DocumentParsedEvent $event): null
    {
        foreach ($event->getDocument()->iterator() as $node) {
            $this->applyRelIfExternal($node);
        }

        return null;
    }

    private function applyRelIfExternal(Node $node): void
    {
        if (! $this->isExternalLink($node)) {
            return;
        }

        $node->data->set('attributes/rel', self::EXTERNAL_LINK_REL);
    }

    private function isExternalLink(Node $node): bool
    {
        return $node instanceof Link && $node->data->get('external', false) === true;
    }
}
