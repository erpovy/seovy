<?php

namespace App\Modules\Analyzer\Rules;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Everything a page rule may look at: the parsed DOM, the extracted page_data row and crawl context.
 */
final class PageContext
{
    public function __construct(
        public readonly string $url,
        public readonly Crawler $dom,
        public readonly array $page,
        public readonly string $projectDomain,
        public readonly ?string $projectName = null,
        public readonly array $settings = [],
    ) {}
}
