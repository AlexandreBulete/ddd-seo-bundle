<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Tests\Unit\Infrastructure;

use AlexandreBulete\DddFoundation\Application\Query\QueryBusInterface;
use AlexandreBulete\DddFoundation\Infrastructure\Locale\ConfiguredLocales;
use AlexandreBulete\DddSeoBundle\Application\Query\FindSitemapExclusions\SitemapExclusions;
use AlexandreBulete\DddSeoBundle\Infrastructure\Config\SeoKinds;
use AlexandreBulete\DddSeoBundle\Infrastructure\Sitemap\RouteSitemapSource;
use AlexandreBulete\DddSeoBundle\Infrastructure\Sitemap\SitemapEntry;
use AlexandreBulete\DddSeoBundle\Infrastructure\Sitemap\SitemapSourceInterface;
use AlexandreBulete\DddSeoBundle\Infrastructure\Symfony\Controller\SitemapAction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SitemapTest extends TestCase
{
    #[Test]
    public function aPageInSeveralLanguagesPointsToEachOfThem(): void
    {
        $xml = self::sitemap(new class implements SitemapSourceInterface {
            public function kind(): string
            {
                return 'post';
            }

            public function entries(): iterable
            {
                $versions = ['fr' => '/blog/lire', 'en' => '/en/blog/read'];
                yield new SitemapEntry('1', '/blog/lire', null, $versions);
                yield new SitemapEntry('2', '/en/blog/read', null, $versions);
                yield new SitemapEntry('3', '/blog/seul', null, ['fr' => '/blog/seul']);
            }
        });

        $urls = $xml->xpath('/s:urlset/s:url');
        self::assertIsArray($urls);
        self::assertCount(3, $urls);
        self::assertSame(
            ['fr' => 'https://site.example/blog/lire', 'en' => 'https://site.example/en/blog/read'],
            self::alternates($urls[1]),
        );
        // Alone in its language: no hreflang.
        self::assertSame([], self::alternates($urls[2]));
    }

    #[Test]
    public function aLocalizedFixedPageIsListedInEachLanguage(): void
    {
        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $name): string => match ($name) {
            'home.fr' => '/',
            'home.en' => '/en',
            'legal' => '/mentions-legales',
            default => throw new RouteNotFoundException($name),
        });
        $source = new RouteSitemapSource(
            new SeoKinds([], ['home' => 'Accueil', 'legal' => 'Mentions légales']),
            $urls,
            new ConfiguredLocales(['fr', 'en'], 'fr'),
        );

        $entries = iterator_to_array($source->entries(), false);

        self::assertSame(['/', '/en', '/mentions-legales'], array_map(static fn (SitemapEntry $entry): string => $entry->url, $entries));
        self::assertSame(['fr' => '/', 'en' => '/en'], $entries[1]->alternates);
        self::assertSame([], $entries[2]->alternates);
    }

    private static function sitemap(SitemapSourceInterface $source): \SimpleXMLElement
    {
        $queryBus = self::createStub(QueryBusInterface::class);
        $queryBus->method('ask')->willReturn(new SitemapExclusions(true, []));

        $response = (new SitemapAction($queryBus, [$source]))(Request::create('https://site.example/sitemap.xml'));
        $xml = new \SimpleXMLElement((string) $response->getContent());
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        return $xml;
    }

    /**
     * @return array<string, string>
     */
    private static function alternates(\SimpleXMLElement $url): array
    {
        $alternates = [];
        foreach ($url->children('http://www.w3.org/1999/xhtml')->link as $link) {
            // Reached through its namespace, the element lists its attributes only on asking.
            $attributes = $link->attributes();
            $alternates[(string) $attributes?->hreflang] = (string) $attributes?->href;
        }

        return $alternates;
    }
}
