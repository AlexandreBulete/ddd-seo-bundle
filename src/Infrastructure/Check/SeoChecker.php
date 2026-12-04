<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Infrastructure\Check;

use AlexandreBulete\DddFoundation\Application\Check\CheckStatus;
use AlexandreBulete\DddFoundation\Application\Check\ContentCheck;
use AlexandreBulete\DddFoundation\Application\Check\ContentCheckerInterface;
use AlexandreBulete\DddSeoBundle\Application\Query\FindSeoHead\SeoHead;
use AlexandreBulete\DddSeoBundle\Domain\Model\SeoEntry;
use AlexandreBulete\DddSeoBundle\Domain\Repository\SeoEntryRepositoryInterface;
use AlexandreBulete\DddSeoBundle\Domain\Repository\SeoSettingsRepositoryInterface;
use AlexandreBulete\DddSeoBundle\Domain\Repository\SeoTemplateRepositoryInterface;
use AlexandreBulete\DddSeoBundle\Domain\ValueObject\SeoFields;
use AlexandreBulete\DddSeoBundle\Infrastructure\Rendering\SeoRenderer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The SEO checks of a content, on what its page shows: the title and the
 * description once the saved fields, the kind's template and the site's
 * pattern are applied — not the fields typed in its SEO block. None on a site
 * kept out of the engines (SEO settings); one on a content kept out on its
 * own, its title and description no longer counting.
 */
final readonly class SeoChecker implements ContentCheckerInterface
{
    /**
     * @param iterable<SeoSubjectInterface>                                        $subjects
     * @param array{title_min: int, title_max: int, description_min: int, url_max: int} $limits
     */
    public function __construct(
        #[AutowireIterator(SeoSubjectInterface::TAG)]
        private iterable $subjects,
        private SeoEntryRepositoryInterface $entries,
        private SeoTemplateRepositoryInterface $templates,
        private SeoSettingsRepositoryInterface $settings,
        private SeoRenderer $renderer,
        #[Autowire(param: 'seo.checks')]
        private array $limits,
    ) {}

    public function supports(string $kind): bool
    {
        return $this->subject($kind) !== null;
    }

    public function check(string $kind, array $ids): array
    {
        $subject = $this->subject($kind);
        $settings = $this->settings->get();
        if ($subject === null || !$settings->indexing) {
            return [];
        }

        $template = $this->templates->get($subject->seoKind());
        $saved = [];
        foreach ($this->entries->ofKind($subject->seoKind()) as $entry) {
            $saved[$entry->target->reference] = $entry;
        }

        $checks = [];
        foreach ($subject->subjects($ids) as $id => $content) {
            $fields = ($saved[$content->reference] ?? null)?->fields() ?? new SeoFields();
            $view = $this->renderer->view(new SeoHead($fields, $template, $settings), $subject->seoKind(), $content->variables);
            $checks[$id] = $view->noindex
                ? [new ContentCheck('seo.indexed', CheckStatus::Review, 'seo.checks.noindex')]
                : [$this->title($view->title), $this->description($view->description), ...$this->url($content->variables['url'] ?? null)];
        }

        return $checks;
    }

    private function title(string $title): ContentCheck
    {
        $length = mb_strlen($title);
        $parameters = ['%count%' => $length, '%min%' => $this->limits['title_min'], '%max%' => $this->limits['title_max'], '%title%' => $title];

        return match (true) {
            $length < $this->limits['title_min'] => new ContentCheck('seo.title', CheckStatus::Review, 'seo.checks.title_short', $parameters),
            $length > $this->limits['title_max'] => new ContentCheck('seo.title', CheckStatus::Review, 'seo.checks.title_long', $parameters),
            default => new ContentCheck('seo.title', CheckStatus::Ok, 'seo.checks.title_ok', $parameters),
        };
    }

    private function description(?string $description): ContentCheck
    {
        if ($description === null) {
            return new ContentCheck('seo.description', CheckStatus::Missing, 'seo.checks.description_missing');
        }
        $length = mb_strlen($description);

        return $length < $this->limits['description_min']
            ? new ContentCheck('seo.description', CheckStatus::Review, 'seo.checks.description_short', ['%count%' => $length, '%min%' => $this->limits['description_min']])
            : new ContentCheck('seo.description', CheckStatus::Ok, 'seo.checks.description_ok', ['%count%' => $length]);
    }

    /**
     * @return list<ContentCheck> none when the subject gives no address
     */
    private function url(mixed $url): array
    {
        if (!is_string($url) || $url === '') {
            return [];
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? $url);
        $length = mb_strlen(rawurldecode($path));
        $parameters = ['%count%' => $length, '%max%' => $this->limits['url_max']];

        return [$length > $this->limits['url_max']
            ? new ContentCheck('seo.url', CheckStatus::Review, 'seo.checks.url_long', $parameters)
            : new ContentCheck('seo.url', CheckStatus::Ok, 'seo.checks.url_ok', $parameters)];
    }

    private function subject(string $kind): ?SeoSubjectInterface
    {
        foreach ($this->subjects as $subject) {
            if ($subject->checkKind() === $kind) {
                return $subject;
            }
        }

        return null;
    }
}
