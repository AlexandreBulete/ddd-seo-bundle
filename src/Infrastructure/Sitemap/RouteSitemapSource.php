<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Infrastructure\Sitemap;

use AlexandreBulete\DddFoundation\Application\Locale\LocalesInterface;
use AlexandreBulete\DddSeoBundle\Infrastructure\Config\SeoKinds;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The application's fixed pages (`seo.routes`), each at its route; first in
 * the sitemap. A route in several languages (Symfony's localized routes,
 * `name.en`, `name.fr`) is one page per language, each pointing to the
 * others.
 */
#[AsTaggedItem(priority: 100)]
final readonly class RouteSitemapSource implements SitemapSourceInterface
{
    public function __construct(
        private SeoKinds $kinds,
        private UrlGeneratorInterface $urls,
        private LocalesInterface $locales,
    ) {}

    public function kind(): string
    {
        return SeoKinds::ROUTE;
    }

    public function entries(): iterable
    {
        foreach (array_keys($this->kinds->routes()) as $route) {
            $versions = $this->versions($route);
            if ($versions === []) {
                try {
                    yield new SitemapEntry($route, $this->urls->generate($route));
                } catch (RoutingException) {
                    // A route that needs parameters, or is gone: not a fixed page.
                }

                continue;
            }
            foreach ($versions as $url) {
                yield new SitemapEntry($route, $url, null, $versions);
            }
        }
    }

    /**
     * @return array<string, string> language code => path, empty when the route is not localized
     */
    private function versions(string $route): array
    {
        if (!$this->locales->isMultilingual()) {
            return [];
        }
        $versions = [];
        foreach ($this->locales->enabled() as $locale) {
            try {
                $versions[$locale->value()] = $this->urls->generate($route . '.' . $locale->value());
            } catch (RoutingException) {
                // Not localized in that language.
            }
        }

        return $versions;
    }
}
