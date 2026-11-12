<?php

namespace Tests\Unit;

use App\Modules\Analyzer\SiteAuditor;
use App\Modules\Crawler\UrlNormalizer;
use PHPUnit\Framework\TestCase;

class SiteAuditorTest extends TestCase
{
    private function page(string $url, array $overrides = []): array
    {
        return $overrides + ['url' => $url, 'status' => 200, 'indexable' => true, 'html' => true, 'title' => 'T '.$url, 'meta' => null, 'content_hash' => $url, 'canonical' => null];
    }

    public function test_canonical_to_redirect_or_noindex_is_flagged_and_canonicalized_pages_are_not_duplicates(): void
    {
        $h = fn ($u) => UrlNormalizer::getHash($u);
        $pages = [
            $h('https://s.test/a') => $this->page('https://s.test/a', ['title' => 'Same', 'canonical' => 'https://s.test/old']),
            $h('https://s.test/b') => $this->page('https://s.test/b', ['title' => 'Same', 'canonical' => 'https://s.test/c']),
            $h('https://s.test/c') => $this->page('https://s.test/c', ['indexable' => false]),
            $h('https://s.test/d') => $this->page('https://s.test/d', ['title' => 'Same', 'canonical' => 'https://s.test/d']),
            $h('https://s.test/e') => $this->page('https://s.test/e', ['title' => 'Same']),
        ];
        $redirects = [$h('https://s.test/old') => $h('https://s.test/d')];

        $result = (new SiteAuditor())->audit($pages, [], $redirects, [], false);
        $codes = array_map(fn ($i) => $i['finding']['rule_code'].' '.$pages[$i['page']]['url'], $result['findings']);
        sort($codes);

        $this->assertSame([
            'CANONICAL_TARGET_INVALID https://s.test/a',
            'CANONICAL_TARGET_INVALID https://s.test/b',
            'DUPLICATE_TITLE https://s.test/d',
            'DUPLICATE_TITLE https://s.test/e',
        ], $codes);
    }
}
