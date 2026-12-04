<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Infrastructure\Check;

/**
 * The contents of one kind, as the SEO checks read them: for each, its
 * reference in the SEO entries and the variables its page renders with (the
 * same as the site's templates give `seo_head`). Declared by the application,
 * which knows what its pages print. Autoconfigured: tagged {@see self::TAG}.
 */
interface SeoSubjectInterface
{
    public const string TAG = 'ddd_seo.subject';

    /**
     * The kind of content of the back-office checks (`blog.post`).
     */
    public function checkKind(): string;

    /**
     * The kind of page in `seo.kinds` (`post`).
     */
    public function seoKind(): string;

    /**
     * @param list<string> $ids as the checks were asked for
     *
     * @return array<string, SeoSubject> by the id as given; an unknown one is left out
     */
    public function subjects(array $ids): array;
}
