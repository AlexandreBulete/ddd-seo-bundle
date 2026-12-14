<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Infrastructure\Check;

/**
 * A kind of content whose SEO an MCP client may read and set: how its ids
 * are written, whether one is online, and which permission changing what
 * engines read of it takes. Implemented next to the content's SEO subject;
 * a kind without one is not offered to the client.
 */
interface SeoContentInterface
{
    public const string TAG = 'ddd_seo.content';

    /**
     * The kind of page in `seo.kinds` (`post`).
     */
    public function seoKind(): string;

    /**
     * The reference the back office saves for this id (its canonical form).
     *
     * @throws \InvalidArgumentException when the id is not one of this kind
     */
    public function reference(string $id): string;

    /**
     * Online, or scheduled: what engines read of it is live. Throws the
     * domain's not-found error for an unknown content.
     */
    public function isLive(string $reference): bool;

    /**
     * The permission that publishes this kind of content (`blog.publish_post`).
     */
    public function publishPermission(): string;
}
