<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Tests\Unit\Infrastructure;

use AlexandreBulete\DddFoundation\Application\Check\CheckStatus;
use AlexandreBulete\DddFoundation\Application\Check\ContentCheck;
use AlexandreBulete\DddSeoBundle\Domain\Model\SeoEntry;
use AlexandreBulete\DddSeoBundle\Domain\Model\SeoSettings;
use AlexandreBulete\DddSeoBundle\Domain\Model\SeoTemplate;
use AlexandreBulete\DddSeoBundle\Domain\Repository\SeoEntryRepositoryInterface;
use AlexandreBulete\DddSeoBundle\Domain\Repository\SeoSettingsRepositoryInterface;
use AlexandreBulete\DddSeoBundle\Domain\Repository\SeoTemplateRepositoryInterface;
use AlexandreBulete\DddSeoBundle\Domain\ValueObject\SeoEntryId;
use AlexandreBulete\DddSeoBundle\Domain\ValueObject\SeoFields;
use AlexandreBulete\DddSeoBundle\Domain\ValueObject\SeoTarget;
use AlexandreBulete\DddSeoBundle\Infrastructure\Check\SeoChecker;
use AlexandreBulete\DddSeoBundle\Infrastructure\Check\SeoSubject;
use AlexandreBulete\DddSeoBundle\Infrastructure\Check\SeoSubjectInterface;
use AlexandreBulete\DddSeoBundle\Infrastructure\Config\SeoKinds;
use AlexandreBulete\DddSeoBundle\Infrastructure\Rendering\SeoRenderer;
use AlexandreBulete\DddSeoBundle\Infrastructure\Rendering\StructuredData;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SeoCheckerTest extends TestCase
{
    #[Test]
    public function the_title_and_description_shown_are_checked_not_the_fields_typed(): void
    {
        $checks = self::checker()->check('blog.post', ['short', 'written']);

        // "Lire — Le site": the site's pattern applied to a short title.
        $short = self::byId($checks['short']);
        self::assertSame(CheckStatus::Review, $short['seo.title']->status);
        self::assertSame('Lire — Le site', $short['seo.title']->parameters['%title%']);
        self::assertSame(CheckStatus::Missing, $short['seo.description']->status);
        self::assertSame(CheckStatus::Review, $short['seo.url']->status);

        // Its SEO block gives a title and a description of the right length.
        $written = self::byId($checks['written']);
        self::assertTrue($written['seo.title']->isOk());
        self::assertTrue($written['seo.description']->isOk());
        self::assertTrue($written['seo.url']->isOk());
    }

    #[Test]
    public function a_content_kept_out_of_the_engines_has_nothing_else_checked(): void
    {
        $checks = self::checker(noindex: true)->check('blog.post', ['written']);

        self::assertSame(['seo.indexed'], array_map(static fn (ContentCheck $check): string => $check->id, $checks['written']));
    }

    #[Test]
    public function a_site_kept_out_of_the_engines_has_no_seo_check(): void
    {
        $settings = SeoSettings::defaults();
        $settings->change(false, null, null, new \DateTimeImmutable());

        self::assertSame([], self::checker(settings: $settings)->check('blog.post', ['written']));
        self::assertFalse(self::checker()->supports('page.page'));
    }

    private static function checker(bool $noindex = false, ?SeoSettings $settings = null): SeoChecker
    {
        $subject = new class implements SeoSubjectInterface {
            public function checkKind(): string
            {
                return 'blog.post';
            }

            public function seoKind(): string
            {
                return 'post';
            }

            public function subjects(array $ids): array
            {
                return [
                    'short' => new SeoSubject('ref-short', ['title' => 'Lire', 'site' => 'Le site', 'url' => '/blog/'.str_repeat('un-titre-bien-trop-long-', 4)]),
                    'written' => new SeoSubject('ref-written', ['title' => 'Lire', 'site' => 'Le site', 'url' => '/blog/lire']),
                ];
            }
        };

        $entries = self::createStub(SeoEntryRepositoryInterface::class);
        $entries->method('ofKind')->willReturn([SeoEntry::set(
            SeoEntryId::generate(),
            new SeoTarget('post', 'ref-written'),
            new SeoFields(
                title: 'Lire lentement : notes sur dix ans de lectures',
                description: str_repeat('Une description écrite pour ce texte. ', 4),
                noindex: $noindex,
            ),
            new \DateTimeImmutable(),
        )]);
        $templates = self::createStub(SeoTemplateRepositoryInterface::class);
        $templates->method('get')->willReturn(SeoTemplate::defaults('post'));
        $settingsRepository = self::createStub(SeoSettingsRepositoryInterface::class);
        $settingsRepository->method('get')->willReturn($settings ?? SeoSettings::defaults());

        $requests = new RequestStack();
        $requests->push(Request::create('https://site.example/admin'));
        $kinds = new SeoKinds(['post' => ['label' => 'Posts', 'variables' => [], 'title' => null, 'description' => null, 'type' => 'article']], []);
        $renderer = new SeoRenderer($kinds, $requests, new StructuredData(self::createStub(UrlGeneratorInterface::class), ['route' => null, 'parameter' => 'q']));

        return new SeoChecker([$subject], $entries, $templates, $settingsRepository, $renderer, ['title_min' => 30, 'title_max' => 60, 'description_min' => 120, 'url_max' => 75]);
    }

    /**
     * @param list<ContentCheck> $checks
     *
     * @return array<string, ContentCheck>
     */
    private static function byId(array $checks): array
    {
        $byId = [];
        foreach ($checks as $check) {
            $byId[$check->id] = $check;
        }

        return $byId;
    }
}
