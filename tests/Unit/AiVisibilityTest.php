<?php

namespace Tests\Unit;

use App\Modules\AiSeo\AiScore;
use App\Modules\AiSeo\EntityAnalyzer;
use App\Modules\AiSeo\LlmsTxt;
use App\Modules\Analyzer\SeoRuleEngine;
use App\Modules\Crawler\SafeHttpResponse;
use PHPUnit\Framework\TestCase;

class AiVisibilityTest extends TestCase
{
    private function signals(string $html, array $headers = []): array
    {
        $response = new SafeHttpResponse('https://example.com/rehber', 'https://example.com/rehber', 200,
            ['content-type' => ['text/html']] + $headers, $html, 50, 50);

        return (new SeoRuleEngine)->analyze($response, 'example.com')['page_data']['ai_signals'];
    }

    public function test_extracts_quotability_signals_from_a_well_structured_article(): void
    {
        $s = $this->signals('<html><head><meta name="author" content="Ayşe Yılmaz">'
            .'<script type="application/ld+json">{"@type":"Article","headline":"x","datePublished":"2026-01-10","dateModified":"2026-06-01"}</script></head>'
            .'<body><header><a href="https://facebook.com/x">fb</a></header><main><h1>Kahve Demleme Rehberi</h1>'
            .'<p>Kahve demleme, öğütülmüş kahvenin sıcak suyla doğru oranda buluşturulmasıdır ve tadı belirler.</p>'
            .'<h2>Kahve nasıl demlenir?</h2><h2>Su sıcaklığı kaç derece olmalı?</h2><h3>Ekipman</h3>'
            .'<ul><li>a</li><li>b</li><li>c</li></ul><table><tr><td>1</td></tr><tr><td>2</td></tr></table>'
            .'<p>Doğru öğütme %30 daha fazla aroma, yanlış sıcaklık %20 acılık demektir (<a href="https://sca.coffee/research">SCA</a>).</p>'
            .'</main><footer><a href="https://instagram.com/x">ig</a></footer></body></html>');

        $this->assertSame(2, $s['question_headings']);
        $this->assertTrue($s['has_list']);
        $this->assertTrue($s['has_table']);
        $this->assertTrue($s['direct_answer']);
        $this->assertSame('Ayşe Yılmaz', $s['author']);
        $this->assertSame('2026-01-10', $s['date_published']);
        $this->assertSame('2026-06-01', $s['date_modified']);
        $this->assertSame(1, $s['external_domains'], 'header/footer social links are not sources');
        $this->assertTrue($s['has_statistics']);
    }

    public function test_bare_page_has_no_quotability_signals(): void
    {
        $s = $this->signals('<html><body><nav><ul><li>a</li><li>b</li><li>c</li></ul></nav><h1>Ürünler</h1><p>Kısa.</p></body></html>',
            ['last-modified' => ['Wed, 01 Jan 2025 00:00:00 GMT']]);

        $this->assertSame(0, $s['question_headings']);
        $this->assertFalse($s['has_list'], 'navigation lists do not count');
        $this->assertFalse($s['direct_answer']);
        $this->assertNull($s['author']);
        $this->assertSame('Wed, 01 Jan 2025 00:00:00 GMT', $s['last_modified_header']);
    }

    public function test_llms_txt_validation_and_generation_from_pages(): void
    {
        $valid = LlmsTxt::validate("# Seovy\n\n> SEO platformu.\n\n## Sayfalar\n- [Ana Sayfa](https://example.com/): giriş\n");
        $this->assertSame([], $valid['issues']);
        $this->assertSame(['https://example.com/'], $valid['links']);

        $invalid = LlmsTxt::validate("Merhaba\nBu bir llms dosyası.");
        $this->assertCount(4, $invalid['issues']);

        $generated = LlmsTxt::generate('Seovy', "SEO\nplatformu", [
            ['url' => 'https://example.com/', 'title' => 'Ana [Sayfa]', 'meta_description' => 'Giriş sayfası'],
            ['url' => 'https://example.com/fiyat', 'title' => 'Fiyat', 'meta_description' => null],
        ]);
        $this->assertSame("# Seovy\n\n> SEO platformu\n\n## Önemli Sayfalar\n\n- [Ana (Sayfa)](https://example.com/): Giriş sayfası\n- [Fiyat](https://example.com/fiyat)\n", $generated);
        $this->assertSame([], LlmsTxt::validate($generated)['issues'], 'generated file passes its own validation');
    }

    public function test_entity_analysis_picks_most_complete_declaration_and_checks_nap(): void
    {
        $result = EntityAnalyzer::analyze([
            ['url' => 'https://example.com/', 'jsonld' => [['@context' => 'https://schema.org', '@graph' => [
                ['@type' => 'Organization', 'name' => 'Seovy', 'url' => 'https://example.com', 'logo' => ['url' => 'https://example.com/l.png'],
                    'telephone' => '+90 212 000 00 00', 'sameAs' => ['https://www.linkedin.com/company/seovy', 'https://www.wikidata.org/wiki/Q1', 'https://x.com/seovy']],
            ]]]],
            ['url' => 'https://example.com/hakkimizda', 'jsonld' => [['@type' => 'Organization', 'name' => 'Seovy', 'telephone' => '0212 999 99 99']]],
            ['url' => 'https://example.com/iletisim', 'jsonld' => []],
        ]);

        $this->assertSame('Seovy', $result['entity']['name']);
        $this->assertSame('https://example.com/l.png', $result['entity']['logo']);
        $this->assertSame(['wikidata', 'linkedin', 'social'], $result['entity']['same_as_kinds']);
        $this->assertFalse($result['nap_consistent']);
        $this->assertSame('https://example.com/hakkimizda', $result['about_page']);
        $this->assertSame('https://example.com/iletisim', $result['contact_page']);
    }

    private function facts(array $overrides = []): array
    {
        return array_replace([
            'robots' => 'ok', 'search_bots_allowed' => 9, 'search_bots_total' => 9, 'blocked_search_bots' => [],
            'start_page_ok' => true, 'pages' => 10, 'js_dependent' => 0,
            'entity' => ['entity' => ['type' => 'Organization', 'name' => 'S', 'url' => 'u', 'logo' => 'l', 'same_as' => ['a', 'b'], 'same_as_kinds' => []],
                'phones' => [], 'nap_consistent' => true, 'about_page' => 'a', 'contact_page' => 'c'],
            'pages_with_jsonld' => 10, 'pages_schema_invalid' => 0, 'pages_good_headings' => 10,
            'pages_question' => 3, 'pages_direct_answer' => 6, 'pages_list_table' => 5, 'pages_statistics' => 3, 'has_faq_schema' => true,
            'https' => true, 'content_pages' => 10, 'content_pages_author' => 5, 'content_pages_dated' => 5, 'dated_pages' => 5, 'fresh_pages' => 5,
            'pages_with_sources' => 3, 'sitemap' => true,
            'llms' => ['found' => true, 'issues' => [], 'broken_links' => []],
            'indexable_pages' => 10, 'shallow_pages' => 10,
        ], $overrides);
    }

    public function test_ai_score_has_no_base_points_and_explains_every_loss(): void
    {
        $perfect = AiScore::calculate($this->facts());
        $this->assertSame(100, $perfect['score']);
        $this->assertSame([], AiScore::findings($perfect['checks']));

        // Blocking search bots costs the access points; blocking is a finding with a fix
        $blocked = AiScore::calculate($this->facts(['search_bots_allowed' => 0, 'blocked_search_bots' => ['OAI-SearchBot']]));
        $this->assertSame(90, $blocked['score']);
        $this->assertSame(10.0, $blocked['components']['access']['losses'][0]['points']);
        $finding = AiScore::findings($blocked['checks'])[0];
        $this->assertSame(['AI_SEARCH_BOTS_BLOCKED', 'ai', 'critical'], [$finding['rule_code'], $finding['category'], $finding['severity']]);
        $this->assertSame(['OAI-SearchBot'], $finding['evidence']['blocked']);

        // A site with nothing gets 0, not a base score; each component lists at most 3 losses, biggest first
        $empty = AiScore::calculate($this->facts([
            'robots' => 'unknown', 'search_bots_allowed' => 0, 'start_page_ok' => false, 'pages' => 0, 'entity' => ['entity' => null, 'phones' => [],
                'nap_consistent' => true, 'about_page' => null, 'contact_page' => null], 'has_faq_schema' => false, 'https' => false, 'sitemap' => false,
            'llms' => ['found' => false, 'issues' => [], 'broken_links' => []], 'content_pages' => 0, 'dated_pages' => 0,
        ]));
        $this->assertSame(0, $empty['score']);
        $this->assertCount(3, $empty['components']['trust']['losses']);
        $this->assertSame(4.0, $empty['components']['trust']['losses'][0]['points']);
    }
}
