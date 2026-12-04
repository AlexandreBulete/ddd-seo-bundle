<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSeoBundle\Infrastructure\Check;

/**
 * One content for the SEO checks: its reference (the SEO target's), and the
 * variables of its page (`title`, `site`, `description`, `url`…).
 */
final readonly class SeoSubject
{
    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(
        public string $reference,
        public array $variables,
    ) {}
}
