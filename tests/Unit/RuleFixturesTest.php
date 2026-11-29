<?php

namespace Tests\Unit;

use App\Modules\Analyzer\SeoRuleEngine;
use App\Modules\Crawler\SafeHttpResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every page rule has a known-bad (positive) and known-good (negative) HTML page in tests/Fixtures/rules.
 * A first-line comment "<!-- fixture url=... ms=... -->" sets the page URL and response time when a rule needs them.
 * Adding a rule: add RULE_CODE.positive.html and RULE_CODE.negative.html there.
 */
class RuleFixturesTest extends TestCase
{
    private const DIR = __DIR__.'/../Fixtures/rules';

    public static function fixtures(): array
    {
        $cases = [];
        foreach (glob(self::DIR.'/*.positive.html') as $positive) {
            $code = basename($positive, '.positive.html');
            $cases["{$code} fires on bad page"] = [$code, $positive, true];
            $cases["{$code} stays quiet on good page"] = [$code, self::DIR."/{$code}.negative.html", false];
        }

        return $cases;
    }

    #[DataProvider('fixtures')]
    public function test_rule_fixture(string $code, string $file, bool $shouldFire): void
    {
        $this->assertFileExists($file);
        $html = file_get_contents($file);
        preg_match('/<!-- fixture ([^>]*)-->/', $html, $m);
        parse_str(str_replace(' ', '&', trim($m[1] ?? '')), $meta);
        $url = $meta['url'] ?? 'https://example.com/page';
        $ms = (int) ($meta['ms'] ?? 50);

        $response = new SafeHttpResponse($url, $url, 200, ['content-type' => ['text/html']], $html, $ms, $ms);
        $codes = array_column((new SeoRuleEngine)->analyze($response, 'example.com', [], 'Seovy')['findings'], 'rule_code');

        $shouldFire
            ? $this->assertContains($code, $codes, "{$code} should fire on ".basename($file))
            : $this->assertNotContains($code, $codes, "{$code} should not fire on ".basename($file));
    }

    public function test_every_phase3_page_rule_has_fixtures(): void
    {
        $rules = ['HEADING_HIERARCHY_SKIP', 'HEADINGS_MISSING_H2', 'HREFLANG_INVALID_CODE', 'HREFLANG_NO_SELF', 'MIXED_CONTENT', 'OG_MISSING',
            'OG_IMAGE_MISSING', 'TWITTER_CARD_MISSING', 'VIEWPORT_MISSING', 'IMAGES_MISSING_DIMENSIONS', 'SLOW_RESPONSE', 'LINK_NOFOLLOW_INTERNAL',
            'URL_TOO_LONG', 'URL_UPPERCASE_OR_UNDERSCORE', 'TITLE_EQUALS_H1', 'TITLE_MISSING_BRAND', 'JS_RENDER_DEPENDENT',
            'SCHEMA_REQUIRED_FIELD_MISSING', 'SCHEMA_RECOMMENDED_FIELD_MISSING'];
        foreach ($rules as $rule) {
            $this->assertFileExists(self::DIR."/{$rule}.positive.html");
            $this->assertFileExists(self::DIR."/{$rule}.negative.html");
        }
    }
}
