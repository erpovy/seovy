<?php

namespace Tests\Unit;

use App\Modules\Analyzer\RulePriority;
use App\Modules\Analyzer\SeoRuleEngine;
use App\Modules\Crawler\SafeHttpResponse;
use PHPUnit\Framework\TestCase;

class PageExtractorTest extends TestCase
{
    private function analyze(string $html): array
    {
        $response = new SafeHttpResponse(
            url: 'https://example.com/page',
            originalUrl: 'https://example.com/page',
            statusCode: 200,
            headers: ['content-type' => ['text/html']],
            body: $html,
            responseTimeMs: 50,
            totalDurationMs: 50
        );

        return (new SeoRuleEngine)->analyze($response, 'example.com')['page_data'];
    }

    public function test_extracts_headings_social_tags_hreflang_and_viewport(): void
    {
        $page = $this->analyze('<html><head>'
            .'<meta name="viewport" content="width=device-width">'
            .'<meta property="og:title" content="OG Başlık"><meta property="OG:Image" content="https://example.com/i.png">'
            .'<meta name="twitter:card" content="summary">'
            .'<link rel="alternate" hreflang="EN" href="https://example.com/en/page">'
            .'</head><body><h2>Neden  biz?</h2><h3>Detay</h3><h2>SSS</h2></body></html>');

        $this->assertSame(['Neden biz?', 'SSS'], $page['headings']['h2']);
        $this->assertSame(['Detay'], $page['headings']['h3']);
        $this->assertSame([], $page['headings']['h6']);
        $this->assertSame(['og:title' => 'OG Başlık', 'og:image' => 'https://example.com/i.png'], $page['og_tags']);
        $this->assertSame(['twitter:card' => 'summary'], $page['twitter_tags']);
        $this->assertSame([['lang' => 'en', 'href' => 'https://example.com/en/page']], $page['hreflang']);
        $this->assertSame('width=device-width', $page['meta_viewport']);
    }

    public function test_extracts_images_internal_anchors_and_main_text(): void
    {
        $page = $this->analyze('<html><body><nav>Menü Menü</nav>'
            .'<main><p>Ana içerik</p><img src="/a.jpg" width="10" height="20"><img src="/b.jpg" alt="B"></main>'
            .'<a href="/hizmet" rel="NoFollow">Hizmet</a><a href="https://other.test/x">Dış</a>'
            .'<a href="/logo"><img src="/l.png" alt="Logo"></a></body></html>');

        $this->assertSame('Ana içerik', $page['text_excerpt'], 'main region preferred over nav');
        $this->assertSame([
            ['src' => '/a.jpg', 'alt' => null, 'width' => '10', 'height' => '20'],
            ['src' => '/b.jpg', 'alt' => 'B', 'width' => null, 'height' => null],
            ['src' => '/l.png', 'alt' => 'Logo', 'width' => null, 'height' => null],
        ], $page['images']);
        $this->assertSame([
            ['url' => 'https://example.com/hizmet', 'anchor' => 'Hizmet', 'rel' => 'nofollow'],
            ['url' => 'https://example.com/logo', 'anchor' => 'Logo', 'rel' => null],
        ], $page['internal_anchors'], 'external links excluded, image alt used as anchor');
    }

    public function test_keeps_valid_jsonld_blocks_and_skips_invalid_ones(): void
    {
        $page = $this->analyze('<html><head>'
            .'<script type="application/ld+json">{"@type":"Organization","name":"Seovy"}</script>'
            .'<script type="application/ld+json">{broken</script>'
            .'</head><body></body></html>');

        $this->assertSame([['@type' => 'Organization', 'name' => 'Seovy']], $page['jsonld']);
    }

    public function test_rule_priority_catalog_and_severity_fallback(): void
    {
        $this->assertSame(['impact' => 5, 'effort' => 1], RulePriority::for('TITLE_MISSING'));
        $this->assertSame(['impact' => 5, 'effort' => 3], RulePriority::for('UNKNOWN_RULE', 'critical'));
        $this->assertSame(['impact' => 1, 'effort' => 3], RulePriority::for('UNKNOWN_RULE', 'notice'));
        $this->assertSame(['impact' => 3, 'effort' => 3], RulePriority::for(null));
    }
}
