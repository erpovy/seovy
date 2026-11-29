<?php

namespace Tests\Unit;

use App\Modules\Analyzer\HealthScore;
use App\Modules\Analyzer\SeoRuleEngine;
use App\Modules\Crawler\SafeHttpResponse;
use PHPUnit\Framework\TestCase;

class SeoRulesTest extends TestCase
{
    protected SeoRuleEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new SeoRuleEngine;
    }

    public function test_extract_text_ignores_markup_and_separates_block_tags(): void
    {
        $html = '<html><head><style>.seo{}</style><script>var seo = 1;</script></head>'
            .'<body><p>Merhaba</p><p>dünya &amp; SEO</p><!-- seo --><a title="seo" href="/seo">bağlantı</a></body></html>';

        $this->assertSame('Merhaba dünya & SEO bağlantı', SeoRuleEngine::extractText($html));
    }

    public function test_count_phrase_matches_whole_words_case_insensitively(): void
    {
        $text = 'SEO aracı seo için. Seovy bir SEO-aracı değil mi? seo';

        $this->assertSame(4, SeoRuleEngine::countPhrase($text, 'seo'));
        $this->assertSame(1, SeoRuleEngine::countPhrase($text, 'seo aracı'));
        $this->assertSame(0, SeoRuleEngine::countPhrase($text, ''));
    }

    public function test_detects_404_not_found(): void
    {
        $response = new SafeHttpResponse(
            url: 'https://example.com/missing-page',
            originalUrl: 'https://example.com/missing-page',
            statusCode: 404,
            headers: ['content-type' => ['text/html']],
            body: '<html><head><title>Not Found</title></head><body>404 Not Found</body></html>',
            responseTimeMs: 80,
            totalDurationMs: 80
        );

        $result = $this->engine->analyze($response, 'example.com');
        $ruleCodes = array_column($result['findings'], 'rule_code');

        $this->assertContains('STATUS_4XX_CLIENT_ERROR', $ruleCodes);
    }

    public function test_detects_missing_title_and_missing_h1(): void
    {
        $response = new SafeHttpResponse(
            url: 'https://example.com/test',
            originalUrl: 'https://example.com/test',
            statusCode: 200,
            headers: ['content-type' => ['text/html']],
            body: '<html><head></head><body><p>No title and no heading here</p></body></html>',
            responseTimeMs: 50,
            totalDurationMs: 50
        );

        $result = $this->engine->analyze($response, 'example.com');
        $ruleCodes = array_column($result['findings'], 'rule_code');

        $this->assertContains('TITLE_MISSING', $ruleCodes);
        $this->assertContains('H1_MISSING', $ruleCodes);
    }

    public function test_detects_multiple_h1_headings(): void
    {
        $response = new SafeHttpResponse(
            url: 'https://example.com/test',
            originalUrl: 'https://example.com/test',
            statusCode: 200,
            headers: ['content-type' => ['text/html']],
            body: '<html><head><title>Geçerli Bir Başlık Örneği ve Test Sayfası</title></head><body><h1>Birinci H1</h1><h1>İkinci H1</h1></body></html>',
            responseTimeMs: 50,
            totalDurationMs: 50
        );

        $result = $this->engine->analyze($response, 'example.com');
        $ruleCodes = array_column($result['findings'], 'rule_code');

        $this->assertContains('H1_MULTIPLE', $ruleCodes);
    }

    public function test_detects_missing_canonical_and_images_without_alt(): void
    {
        $response = new SafeHttpResponse(
            url: 'https://example.com/test',
            originalUrl: 'https://example.com/test',
            statusCode: 200,
            headers: ['content-type' => ['text/html']],
            body: '<html><head><title>Test Sayfası Başlığı Uzunluğu Gayet Uygun</title></head><body><h1>Ana Başlık</h1><img src="banner.jpg"></body></html>',
            responseTimeMs: 50,
            totalDurationMs: 50
        );

        $result = $this->engine->analyze($response, 'example.com');
        $ruleCodes = array_column($result['findings'], 'rule_code');

        $this->assertContains('CANONICAL_MISSING', $ruleCodes);
        $this->assertContains('IMAGES_MISSING_ALT', $ruleCodes);
    }

    public function test_category_health_score_formula(): void
    {
        $perfect = HealthScore::calculate(10, []);
        $this->assertSame(100.0, $perfect['score']);
        $this->assertSame(100.0, $perfect['categories']['meta']);

        // 2 pages: one critical meta issue (10 pts of 20 max) -> meta 50; the repeated rule on page 1 counts once
        $result = HealthScore::calculate(2, [
            ['category' => 'meta', 'severity' => 'critical', 'crawled_page_id' => 1, 'rule_code' => 'TITLE_MISSING'],
            ['category' => 'links', 'severity' => 'notice', 'crawled_page_id' => 1, 'rule_code' => 'LINK_EMPTY_ANCHOR'],
            ['category' => 'links', 'severity' => 'notice', 'crawled_page_id' => 1, 'rule_code' => 'LINK_EMPTY_ANCHOR'],
        ]);
        $this->assertSame(50.0, $result['categories']['meta']);
        $this->assertSame(95.0, $result['categories']['links']);
        // (50 × 15 + 95 × 10 + 100 × 75) / 100
        $this->assertSame(92.0, $result['score']);
    }
}
