# ddd-seo-bundle

SEO as a reusable DDD Bounded Context for Symfony: the title, description,
canonical address and share tags of every page, **templates by kind of
content**, **structured data** (JSON-LD), **permanent redirects**, `sitemap.xml` and `robots.txt` — all edited in a Sylius back office
by whoever takes care of the site's search ranking, without a deploy.

The bundle knows no content. SEO hangs on a **page**: a kind the application
declares (`review`, `post`, `route` for its fixed pages…) and a reference (the
content's id, or the route name).

## Installation

```bash
composer require alexandrebulete/ddd-seo-bundle
bin/console doctrine:migrations:migrate
```

The Flex recipe registers the bundle and imports its routes (`/sitemap.xml`,
`/robots.txt`). The `seo_entry`, `seo_template` and `seo_settings` tables come
with the bundle's own migration. Remove any static `public/robots.txt`: it
would be served instead.

## What wins

For each page, field by field:

1. what was **set by hand** on that page (back office);
2. else the **template of its kind**, saved in the back office;
3. else the application's default for the kind (`seo.kinds.<kind>.title`);
4. else the site-wide title pattern (`{title} — {site}` by default) — and, for
   the description, the content's own text, cut between words.

A page is kept out of the engines (`noindex, follow`, out of the sitemap) when
it is set so by hand, when the template passes `noindex: true` (a combination
of filters, a search), or for the whole site while indexing is turned off in
the settings — a test copy, a site not yet live: robots.txt then disallows
everything and the sitemap is empty.

## Configuration

```yaml
seo:
    kinds:
        review:
            label: Reviews
            type: book                          # Open Graph type
            title: '{title}, {author} — {site}' # default pattern; null: the site's
            description: ~                      # null: the content's own text
            variables:                          # listed in the back office
                title: book title
                author: author
                site: site name
            preview:                            # back-office preview: the form
                title: title                    # field(s) holding each variable
                author: [firstName, lastName]   # joined by a space
                description: [summary, body]    # the first one filled
    routes:                                     # fixed pages: route => label
        home: Home
        blog: Blog
    forms:                                      # back-office forms that get a SEO block
        App\Library\Infrastructure\Form\BookType: review
    search: { route: search, parameter: q }     # announced in the structured data
    admin:
        enabled: true                           # false for a headless setup
```

The `route` kind is built in: its pages are `seo.routes`, listed on the
back-office screen **SEO → Site pages**.

## The search preview

The SEO block of a back-office form shows the page as a search result. Left
empty, a field shows what the page will really get: the pattern that applies,
filled as the form is typed from the fields listed in the kind's `preview`.
Variables that are not in the form, the same for every page — the site's
name — come from a service of the application:

```php
final readonly class SeoPreviewSite implements SeoPreviewVariablesInterface
{
    public function variables(): array
    {
        return ['site' => 'My site'];
    }
}
// config/services.php
$services->alias(SeoPreviewVariablesInterface::class, SeoPreviewSite::class);
```

## In the layout

```twig
<head>
    {{ seo_head(seo_kind|default('route'),
                seo_ref|default(app.request.attributes.get('_route')),
                {site: 'My site', locale: 'en_US'}|merge(seo_vars|default({}))) }}
</head>
```

and in a page:

```twig
{% set seo_kind = 'review' %}
{% set seo_ref = book.id %}
{% set seo_vars = {title: book.title, author: book.author, description: book.summary, image: cover_url} %}
```

`seo_head()` prints the title, description, robots, canonical, Open Graph and
Twitter card tags. `seo_view()` gives the same values for a template that
prints them itself. Variables with a meaning of their own:

| Variable | Role |
|---|---|
| `title`, `description` | the content's own, the last resort — and the share title |
| `url` | canonical address when none was set by hand (else the current one, without its query string) |
| `image` | share image, absolute or a path of this site |
| `noindex` | `true` keeps the page out of the engines |
| `type` | Open Graph type, instead of the kind's |
| `site`, `locale` | site name, `og:locale` |
| `schema` | the page's schema.org node (see below) |
| `breadcrumbs` | its trail: `[{name, url}, …]`, the last one is the page |

Every other variable only fills the templates.

## Structured data

`seo_head()` also prints one JSON-LD `@graph`:

- `WebSite`, with a `SearchAction` when `seo.search` names a route;
- `Person`, when **SEO → Settings** names who writes the site (with the page
  about them and their profiles elsewhere);
- the page's node, from the `schema` variable — built by the template, which
  knows its content:

  ```twig
  schema: {'@type': 'Review', name: book.title, reviewRating: {'@type': 'Rating', ratingValue: 4.5, bestRating: 5},
           itemReviewed: {'@type': 'Book', name: book.title, author: {'@type': 'Person', name: author}}},
  ```

  The bundle adds its `@id`, `url` and `inLanguage`; the site's person as
  `author` and `publisher` of an `Article`, `BlogPosting` or `Review`; the
  site as `isPartOf` of a `…Page`, and the person as `mainEntity` of an
  `AboutPage`. Empty values are dropped, at any depth;
- a `BreadcrumbList`, from `breadcrumbs`;
- what was set by hand on the page (**SEO** block, JSON-LD field): an object
  or a list of objects, each with its `@type`.

Each kind's template has a switch: off, the page's node and trail are left
out; the site and what was set by hand stay.

## The SEO block of a content

Each form listed in `seo.forms` gets a **SEO** block once the content exists
(its id is the reference): title, description, canonical, noindex, share title
and text, structured data. All empty: the page follows its template again. The form's data
must expose the id, as `getId()` or a property `id` (a `Uid` is read in its
RFC 4122 form, as an `IdentifierVO` prints itself).

Above the fields, a **Google preview** follows what is typed (title,
description, canonical address, noindex), with counters against the usual
cut: about 60 characters for a title, 155 for a description. It is a form
theme (`@DddSeo/form/seo_fields.html.twig`), registered with the admin.

## Redirects

A redirect sends an old address of the site to a new one, for good (301):
a path of this site to a path or an `http(s)://` address. It answers **only
where the site answers 404**, on GET and HEAD: a redirect never hides a page
that exists. The query string follows, unless the target has its own.

- **No chains**: whatever led to the old address now leads to the new one; a
  visitor is sent once.
- **Back to an old address**: its redirect is dropped, the page answers again.
- Each redirect counts its visits: one nobody follows any more can go.

The back office lists them, by hand or automatic (**SEO → Redirects**). The
bundle knows no content, so the application adds the automatic ones, when a
content's address changes — from a listener on its own event:

```php
#[AsEventListener]
public function onPost(PostSlugChanged $event): void
{
    $this->commandBus->dispatch(new AddRedirectCommand(
        new RedirectSource($this->urls->generate('post', ['slug' => $event->previousSlug])),
        new RedirectTarget($this->urls->generate('post', ['slug' => $event->slug])),
        automatic: true,
    ));
}
```

Dispatched within the content's use case, the command runs as the system:
whoever renamed the content needs no redirect permission.

## The sitemap

One `SitemapSourceInterface` per kind, in the application — only what a
visitor can see:

```php
final readonly class ReviewSitemapSource implements SitemapSourceInterface
{
    public function kind(): string { return 'review'; }

    public function entries(): iterable
    {
        foreach ($this->publishedReviews() as $book) {
            yield new SitemapEntry((string) $book->id, $this->urls->generate('review', ['slug' => $book->slug]), $book->updatedAt);
        }
    }
}
```

Autoconfigured. The fixed pages come first; a page set to noindex, or whose
canonical points elsewhere, is left out.

### In several languages

An entry lists the page in every language it exists in, itself included —
written as `xhtml:link rel="alternate" hreflang` links. Each version is an
entry of its own, with the same list:

```php
$versions = ['fr' => '/blog/lire', 'en' => '/en/blog/read'];
yield new SitemapEntry($id, '/blog/lire', $updatedAt, $versions);
yield new SitemapEntry($translationId, '/en/blog/read', $updatedAt, $versions);
```

A page with a single version gets no link. The fixed pages do it on their
own: a localized route (`home.fr`, `home.en`, as Symfony's localized routes
or `ddd_localized` name them) is listed once per language.

## Checks

With `ddd-sylius-bundle`'s content checks, the SEO of a content is checked on
what its page **shows**: the title and description once its SEO block, its
kind's template and the site's pattern are applied.

- the title shown is 30 to 60 characters long (Google cuts it beyond);
- there is a description, of 120 characters at least;
- the address is 75 characters at most;
- a content kept out of the engines gets a single check saying so; a site
  kept out of them (settings) gets none.

The application tells, per kind of content, what its page renders with — the
same variables its templates give `seo_head`:

```php
final readonly class PostSeoSubject implements SeoSubjectInterface
{
    public function checkKind(): string { return 'blog.post'; }  // the content checks' kind
    public function seoKind(): string { return 'post'; }         // seo.kinds

    public function subjects(array $ids): array
    {
        $subjects = [];
        foreach ($this->posts($ids) as $id => $post) {
            $subjects[$id] = new SeoSubject($post->id->toRfc4122(), ['title' => $post->title, 'site' => $this->siteName, 'url' => '/blog/' . $post->slug]);
        }

        return $subjects;
    }
}
```

```yaml
seo:
    checks: { title_min: 30, title_max: 60, description_min: 120, url_max: 75 }
```

## Use cases

Commands: `SaveSeoEntry`, `ChangeSeoTemplate`, `ChangeSeoSettings`,
`AddRedirect`, `ChangeRedirect`, `RemoveRedirect`, `FollowRedirect`
(`#[PublicAccess]`).
Queries: `FindSeoHead` and `FindSitemapExclusions` (`#[PublicAccess]`),
`FindSeoEntry`, `FindSeoEntries`, `FindSeoTemplate`, `FindSeoSettings`,
`FindRedirect`, `FindRedirects`.

Permissions: `seo.edit` (a page's SEO, the fixed pages), `seo.configure`
(templates, settings) and `seo.redirect` (redirects).

## MCP tools

An MCP client (Claude, through [ddd-mcp-bundle](https://github.com/AlexandreBulete/ddd-mcp-bundle))
reads what search results print and sets it: `get_seo` (the fields set by
hand, what the page shows once its template is applied, with lengths and
limits) and `set_seo` (title, description, noindex, share texts). Fixed pages
are reached as kind `route`. The tools load only when ddd-mcp-bundle is installed (`composer
require alexandrebulete/ddd-mcp-bundle`); they call the use cases through the
buses, so an agent can do exactly what its role may, nothing more.

Each kind of content is offered by implementing `SeoContentInterface` next to
its `SeoSubjectInterface` (autoconfigured, tag `ddd_seo.content`): how its ids
are written, whether one is online, and the permission that publishes it.
Changing what engines read of a content online takes that permission.

```php
final readonly class PostSeoContent implements SeoContentInterface
{
    public function __construct(private QueryBusInterface $queryBus) {}

    public function seoKind(): string { return 'post'; }

    public function reference(string $id): string { return PostId::fromString($id)->toRfc4122(); }

    public function isLive(string $reference): bool
    {
        return PostStatus::Published === $this->queryBus->ask(new FindPostQuery(PostId::fromString($reference)))->status;
    }

    public function publishPermission(): string { return 'blog.publish_post'; }
}
```

## Seams

Ports bound in `config/services.php`, to rebind in the application:

| Port | Default | Rebind for |
|---|---|---|
| `DomainEventPublisherInterface` | `ImmediateEventPublisher` (in-process, in the transaction) | an outbox |
| `SeoEntryRepositoryInterface` | Doctrine | another storage |
| `SeoTemplateRepositoryInterface` | Doctrine | another storage |
| `SeoSettingsRepositoryInterface` | Doctrine | another storage |
| `RedirectRepositoryInterface` | Doctrine | another storage |

## Development

```bash
composer qa    # phpstan (max, strict) + deptrac + phpunit
```

Integration tests run on SQLite in memory, or on the database given by
`DDD_TEST_DATABASE_URL` (CI: PostgreSQL, MySQL, SQLite).

## License

MIT
