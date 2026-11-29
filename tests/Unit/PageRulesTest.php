<?php

namespace Tests\Unit;

use App\Modules\Analyzer\InternalLinkSuggester;
use App\Modules\Analyzer\SeoRuleEngine;
use App\Modules\Analyzer\SiteAuditor;
use App\Modules\Crawler\SafeHttpResponse;
use App\Modules\Crawler\UrlNormalizer;
use PHPUnit\Framework\TestCase;

class PageRulesTest extends TestCase
{
    private function findings(string $html, string $url = 'https://example.com/page', int $ms = 50, int $status = 200, ?string $name = 'Seovy'): array
    {
        $response = new SafeHttpResponse(
            url: $url,
            originalUrl: $url,
            statusCode: $status,
            headers: ['content-type' => ['text/html']],
            body: $html,
            responseTimeMs: $ms,
            totalDurationMs: $ms
        );
        $findings = (new SeoRuleEngine)->analyze($response, 'example.com', [], $name)['findings'];

        return array_column($findings, null, 'rule_code');
    }

    public function test_bare_page_triggers_social_mobile_and_brand_rules(): void
    {
        $codes = array_keys($this->findings('<html><head><title>Hakkımızda</title></head><body><h1>Hakkımızda</h1></body></html>'));

        foreach (['OG_MISSING', 'TWITTER_CARD_MISSING', 'VIEWPORT_MISSING', 'TITLE_EQUALS_H1', 'TITLE_MISSING_BRAND'] as $code) {
            $this->assertContains($code, $codes);
        }
        $this->assertNotContains('OG_IMAGE_MISSING', $codes, 'OG_MISSING already covers a page without any OG tags');
    }

    public function test_well_formed_page_has_none_of_the_new_findings(): void
    {
        $codes = array_keys($this->findings('<html><head><title>Hizmetler | Seovy</title>'
            .'<meta name="viewport" content="width=device-width"><meta property="og:title" content="x"><meta property="og:image" content="https://example.com/i.png">'
            .'<meta name="twitter:card" content="summary_large_image">'
            .'<script type="application/ld+json">{"@type":"Organization","name":"Seovy","url":"https://example.com","logo":"https://example.com/l.png","sameAs":["https://x.com/seovy"]}</script>'
            .'</head><body><h1>SEO Hizmetleri</h1><h2>Neden</h2><h3>Detay</h3><img src="https://example.com/a.jpg" alt="a" width="10" height="10"></body></html>'));

        $new = ['HEADING_HIERARCHY_SKIP', 'HEADINGS_MISSING_H2', 'HREFLANG_INVALID_CODE', 'HREFLANG_NO_SELF', 'MIXED_CONTENT', 'OG_MISSING',
            'OG_IMAGE_MISSING', 'TWITTER_CARD_MISSING', 'VIEWPORT_MISSING', 'IMAGES_MISSING_DIMENSIONS', 'SLOW_RESPONSE', 'LINK_NOFOLLOW_INTERNAL',
            'URL_TOO_LONG', 'URL_UPPERCASE_OR_UNDERSCORE', 'TITLE_EQUALS_H1', 'TITLE_MISSING_BRAND', 'JS_RENDER_DEPENDENT',
            'SCHEMA_REQUIRED_FIELD_MISSING', 'SCHEMA_RECOMMENDED_FIELD_MISSING'];
        $this->assertSame([], array_values(array_intersect($new, $codes)));
    }

    public function test_heading_skip_mixed_content_nofollow_and_image_dimensions(): void
    {
        $f = $this->findings('<html><body><h1>A</h1><h2>B</h2><h4>Atlanan</h4>'
            .'<img src="http://cdn.example.com/a.jpg"><script src="http://cdn.example.com/a.js"></script>'
            .'<a href="/ic" rel="nofollow">İç</a></body></html>');

        $this->assertSame([['from' => 'h2', 'to' => 'h4', 'text' => 'Atlanan']], $f['HEADING_HIERARCHY_SKIP']['evidence']['skips']);
        $this->assertSame(2, $f['MIXED_CONTENT']['evidence']['count']);
        $this->assertSame(['https://example.com/ic'], $f['LINK_NOFOLLOW_INTERNAL']['evidence']['urls']);
        $this->assertSame(1, $f['IMAGES_MISSING_DIMENSIONS']['evidence']['count']);
    }

    public function test_slow_response_severity_and_url_format(): void
    {
        $this->assertSame('warning', $this->findings('<html></html>', ms: 1200)['SLOW_RESPONSE']['severity']);
        $this->assertSame('critical', $this->findings('<html></html>', ms: 2500)['SLOW_RESPONSE']['severity']);

        $f = $this->findings('<html></html>', 'https://example.com/Urun_Detay/%C3%BCr%C3%BCn');
        $this->assertArrayHasKey('URL_UPPERCASE_OR_UNDERSCORE', $f);
        $this->assertArrayNotHasKey('URL_UPPERCASE_OR_UNDERSCORE', $this->findings('<html></html>', 'https://example.com/%C3%BCr%C3%BCn-detay'),
            'uppercase percent-escapes are not uppercase paths');
    }

    public function test_content_rules_skip_non_200_pages(): void
    {
        $codes = array_keys($this->findings('<html><body></body></html>', status: 404));

        $this->assertContains('STATUS_4XX_CLIENT_ERROR', $codes);
        $this->assertNotContains('VIEWPORT_MISSING', $codes);
    }

    public function test_js_rendered_shell_is_flagged(): void
    {
        $f = $this->findings('<html><body><div id="root"></div><script src="/a.js"></script></body></html>');

        $this->assertArrayHasKey('JS_RENDER_DEPENDENT', $f);
    }

    public function test_hreflang_invalid_code_and_missing_self_reference(): void
    {
        $f = $this->findings('<html><head><link rel="alternate" hreflang="en-UK" href="https://example.com/en/page">'
            .'<link rel="alternate" hreflang="tr" href="https://example.com/tr/page"></head></html>');

        $this->assertSame('en-uk', $f['HREFLANG_INVALID_CODE']['evidence']['invalid'][0]['lang']);
        $this->assertArrayHasKey('HREFLANG_NO_SELF', $f);
    }

    public function test_schema_required_and_recommended_fields(): void
    {
        $f = $this->findings('<html><head><script type="application/ld+json">'
            .'{"@context":"https://schema.org","@graph":[{"@type":"Product","name":"Kalem"},{"@type":"Organization","name":"Seovy"}]}'
            .'</script></head></html>');

        $this->assertSame([['type' => 'Product', 'missing' => ['offers|review|aggregateRating']]], $f['SCHEMA_REQUIRED_FIELD_MISSING']['evidence']['entities']);
        $this->assertContains(['type' => 'Organization', 'missing' => ['url', 'logo', 'sameAs']], $f['SCHEMA_RECOMMENDED_FIELD_MISSING']['evidence']['entities']);
    }

    public function test_hreflang_return_links_are_checked_site_wide(): void
    {
        $page = fn (string $url, array $hreflang) => ['url' => $url, 'status' => 200, 'indexable' => true, 'html' => true, 'title' => $url,
            'meta' => null, 'content_hash' => $url, 'canonical' => null, 'hreflang' => $hreflang];
        $tr = 'https://example.com/tr';
        $en = 'https://example.com/en';
        $hash = fn (string $url) => UrlNormalizer::getHash($url);

        $result = (new SiteAuditor)->audit([
            $hash($tr) => $page($tr, [$tr, $en]),
            $hash($en) => $page($en, [$en]),
        ], [], [], [], false);

        $noReturn = array_values(array_filter($result['findings'], fn ($f) => $f['finding']['rule_code'] === 'HREFLANG_NO_RETURN'));
        $this->assertCount(1, $noReturn);
        $this->assertSame($hash($tr), $noReturn[0]['page']);
        $this->assertSame([$en], $noReturn[0]['finding']['evidence']['alternates_without_return']);
    }

    public function test_internal_link_suggestions_match_terms_and_skip_existing_links(): void
    {
        $target = ['url' => 'https://example.com/seo-danismanligi', 'title' => 'SEO Danışmanlığı Hizmeti | Seovy', 'h1_tags' => ['SEO Danışmanlığı']];
        $page = fn (string $url, string $text, array $anchors = [], int $inlinks = 0) => ['url' => $url, 'title' => $url, 'text_excerpt' => $text,
            'internal_anchors' => $anchors, 'status_code' => 200, 'inlinks_count' => $inlinks];

        $suggestions = InternalLinkSuggester::suggest($target, [
            $page('https://example.com/blog/a', 'Küçük işletmeler için seo danışmanlığı neden önemli?'),
            $page('https://example.com/blog/b', 'Bu yazıda hizmeti anlatıyoruz.'),
            $page('https://example.com/blog/c', 'SEO danışmanlığı hakkında', [['url' => 'https://example.com/seo-danismanligi', 'anchor' => 'x', 'rel' => null]]),
            $page('https://example.com/seo-danismanligi', 'SEO danışmanlığı'),
            $page('https://example.com/blog/d', 'Sadece seo kelimesi geçiyor.'),
        ]);

        $this->assertSame(['https://example.com/blog/a'], array_column($suggestions, 'url'));
        $this->assertSame('seo danışmanlığı', $suggestions[0]['matched_phrase']);
        $this->assertStringContainsString('seo danışmanlığı', $suggestions[0]['snippet']);
    }
}
