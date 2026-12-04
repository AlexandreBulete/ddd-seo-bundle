<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Infrastructure\Sitemap;

/**
 * One public page for the sitemap: its reference (to honour what was set by
 * hand on it), its address (absolute, or a path of this site), when it last
 * changed, and on a site in several languages, the same page in each of them
 * (itself included), written as hreflang links.
 */
final readonly class SitemapEntry
{
    public function __construct(
        public string $reference,
        public string $url,
        public ?\DateTimeImmutable $lastModified = null,
        /** @var array<string, string> language code => address (absolute, or a path of this site) */
        public array $alternates = [],
    ) {}
}
