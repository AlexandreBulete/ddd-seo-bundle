<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Infrastructure\Mcp;

use AlexandreBulete\DddMcpBundle\Tool\LiveText;
use AlexandreBulete\DddMcpBundle\Tool\ToolsInstructions;
use AlexandreBulete\DddMcpBundle\Tool\UseCases;
use AlexandreBulete\DddSeoBundle\Application\Command\SaveSeoEntry\SaveSeoEntryCommand;
use AlexandreBulete\DddSeoBundle\Application\Query\FindSeoHead\FindSeoHeadQuery;
use AlexandreBulete\DddSeoBundle\Domain\ValueObject\SeoFields;
use AlexandreBulete\DddSeoBundle\Domain\ValueObject\SeoTarget;
use AlexandreBulete\DddSeoBundle\Infrastructure\Check\SeoContentInterface;
use AlexandreBulete\DddSeoBundle\Infrastructure\Check\SeoSubjectInterface;
use AlexandreBulete\DddSeoBundle\Infrastructure\Config\SeoKinds;
use AlexandreBulete\DddSeoBundle\Infrastructure\Rendering\SeoRenderer;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * What search engines read of each page, as an MCP client sees it: the
 * fields set by hand, and what the page prints once its kind's template is
 * applied. The kinds of content come from the application (SeoContentInterface),
 * plus "route" for the fixed pages. Loaded only when ddd-mcp-bundle is installed.
 */
final readonly class SeoTools implements ToolsInstructions
{
    private const string ROUTE = 'route';

    /** @var array<string, SeoSubjectInterface> by SEO kind */
    private array $subjects;

    /** @var array<string, SeoContentInterface> by SEO kind */
    private array $contents;

    /**
     * @param iterable<SeoSubjectInterface>                                             $subjects
     * @param iterable<SeoContentInterface>                                             $contents
     * @param array{title_min: int, title_max: int, description_min: int, url_max: int} $limits
     */
    public function __construct(
        private UseCases $useCases,
        private LiveText $liveText,
        private SeoRenderer $renderer,
        private SeoKinds $kinds,
        #[AutowireIterator(SeoSubjectInterface::TAG)]
        iterable $subjects,
        #[AutowireIterator(SeoContentInterface::TAG)]
        iterable $contents,
        #[Autowire(param: 'seo.checks')]
        private array $limits,
    ) {
        $subjectsByKind = [];
        foreach ($subjects as $subject) {
            $subjectsByKind[$subject->seoKind()] = $subject;
        }
        $this->subjects = $subjectsByKind;
        $contentsByKind = [];
        foreach ($contents as $content) {
            $contentsByKind[$content->seoKind()] = $content;
        }
        $this->contents = $contentsByKind;
    }

    public static function instructions(): string
    {
        return 'SEO: get_seo shows what search results print for a content or a fixed page ("shown", with lengths and limits); set_seo sets the title, description, noindex or share texts, in the content\'s language. Leave a field to its template unless the author wants it by hand; never mark a page noindex unless asked.';
    }

    /**
     * Reads the SEO of a content (a post, a page… : the kinds this tool's errors list) or of a fixed page of the site ("route": the home page, the lists…).
     * "fields" are what was set by hand (null: the kind's template decides). "shown" is what the page prints once the template is applied: its title and description as search results show them, with their lengths and the recommended limits; null for a fixed page, whose template is filled by the page itself.
     * "noindex" true keeps the page out of search engines; while the whole site is kept out (SEO settings), "siteIndexed" is false and every page is.
     *
     * @param string $kind the kind of content ("post", "page"…), or "route" for a fixed page
     * @param string $id   the content's id, or for "route" the fixed page's name (see the "routes" this tool lists)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_seo', annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false))]
    public function get(string $kind, string $id): array
    {
        $target = $this->target($kind, $id);
        $head = $this->useCases->ask(new FindSeoHeadQuery($target));
        $fields = $head->fields;

        $shown = null;
        $subject = $this->subjects[$kind] ?? null;
        $content = $subject?->subjects([$target->reference])[$target->reference] ?? null;
        if (null !== $content) {
            $view = $this->renderer->view($head, $kind, $content->variables);
            $shown = [
                'title' => $view->title,
                'titleLength' => mb_strlen($view->title),
                'description' => $view->description,
                'descriptionLength' => null === $view->description ? 0 : mb_strlen($view->description),
                'noindex' => $view->noindex,
            ];
        }

        return [
            'kind' => $kind,
            'id' => $target->reference,
            'fields' => [
                'title' => $fields->title,
                'description' => $fields->description,
                'noindex' => $fields->noindex,
                'shareTitle' => $fields->shareTitle,
                'shareDescription' => $fields->shareDescription,
            ],
            'shown' => $shown,
            'siteIndexed' => $head->settings->indexing,
            'limits' => [
                'titleMin' => $this->limits['title_min'],
                'titleMax' => $this->limits['title_max'],
                'descriptionMin' => $this->limits['description_min'],
                'descriptionMax' => SeoRenderer::DESCRIPTION_MAX_LENGTH,
            ],
            'routes' => self::ROUTE === $kind ? array_keys($this->kinds->routes()) : null,
        ];
    }

    /**
     * Sets the SEO of a content or a fixed page ("route"). Each field left out (null) keeps its value; an empty string clears it (the template decides again).
     * Write the title and description in the content's language, within the limits get_seo gives. On a content online (or scheduled), this changes what engines read: it needs the permission to publish that kind of content. A fixed page is always online.
     *
     * @param string      $kind             the kind of content ("post", "page"…), or "route" for a fixed page
     * @param string      $id               the content's id, or the fixed page's name
     * @param string|null $title            the title search results show
     * @param string|null $description      the description search results show
     * @param bool|null   $noindex          true keeps this page out of search engines
     * @param string|null $shareTitle       the title shown when the page is shared (social networks)
     * @param string|null $shareDescription the description shown when the page is shared
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'set_seo', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false))]
    public function set(
        string $kind,
        string $id,
        ?string $title = null,
        ?string $description = null,
        ?bool $noindex = null,
        ?string $shareTitle = null,
        ?string $shareDescription = null,
    ): array {
        if (null === $title && null === $description && null === $noindex && null === $shareTitle && null === $shareDescription) {
            throw new ToolCallException('Nothing to set: give at least one of title, description, noindex, shareTitle, shareDescription.');
        }
        $target = $this->target($kind, $id);
        $content = $this->contents[$kind] ?? null;
        if (null !== $content) {
            // What engines read of a content online is live.
            $this->liveText->guard($this->useCases->attempt(static fn (): bool => $content->isLive($target->reference)), $content->publishPermission(), $kind);
        }
        $current = $this->useCases->ask(new FindSeoHeadQuery($target))->fields;

        try {
            $fields = new SeoFields(
                self::changed($title, $current->title),
                self::changed($description, $current->description),
                $current->canonical,
                $noindex ?? $current->noindex,
                self::changed($shareTitle, $current->shareTitle),
                self::changed($shareDescription, $current->shareDescription),
                $current->jsonLd,
            );
        } catch (\InvalidArgumentException $e) {
            throw new ToolCallException(\sprintf('Refused: %s', $e->getMessage()), 0, $e);
        }
        $this->useCases->dispatch(new SaveSeoEntryCommand($target, $fields));

        return $this->get($kind, $target->reference);
    }

    private function target(string $kind, string $id): SeoTarget
    {
        if (self::ROUTE === $kind) {
            if (!\array_key_exists($id, $this->kinds->routes())) {
                throw new ToolCallException(\sprintf('Refused: "%s" is not a fixed page. Fixed pages: %s.', $id, implode(', ', array_keys($this->kinds->routes()))));
            }

            return new SeoTarget($kind, $id);
        }
        $content = $this->contents[$kind] ?? null;
        if (null === $content) {
            throw new ToolCallException(\sprintf('Refused: unknown kind "%s". Kinds: %s.', $kind, implode(', ', [...array_keys($this->contents), self::ROUTE])));
        }

        try {
            return new SeoTarget($kind, $content->reference($id));
        } catch (\InvalidArgumentException) {
            throw new ToolCallException(\sprintf('"%s" is not a %s id: take one from list_%ss.', $id, $kind, $kind));
        }
    }

    private static function changed(?string $given, ?string $current): ?string
    {
        return null === $given ? $current : ('' === trim($given) ? null : $given);
    }
}
