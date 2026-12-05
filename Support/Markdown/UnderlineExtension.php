<?php

declare(strict_types=1);

namespace Studeo\Forum\Support\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\ExtensionInterface;

final class UnderlineExtension implements ExtensionInterface
{
    public function register(EnvironmentBuilderInterface $environment): void
    {
        $transformer = new UnderlineTransformer;

        $environment->addEventListener(
            DocumentParsedEvent::class,
            static fn (DocumentParsedEvent $event) => $transformer->transformDocument($event),
            0,
        );
        $environment->addRenderer(Underline::class, new UnderlineRenderer);
    }
}
