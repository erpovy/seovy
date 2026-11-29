<?php

namespace App\Modules\Analyzer;

/**
 * Impact (how much fixing it helps) and effort (how hard the fix is), both 1-5, per rule code.
 * Feeds the priority matrix: high impact + low effort = quick win.
 */
final class RulePriority
{
    /** @var array<string, array{0: int, 1: int}> rule_code => [impact, effort] */
    private const RULES = [
        'PAGE_UNREACHABLE' => [5, 3],
        'STATUS_5XX_SERVER_ERROR' => [5, 3],
        'STATUS_4XX_CLIENT_ERROR' => [4, 2],
        'SECURITY_NON_HTTPS' => [5, 3],
        'BROKEN_INTERNAL_LINK' => [4, 2],
        'REDIRECT_CHAIN' => [3, 2],
        'ROBOTS_NOINDEX' => [4, 1],
        'CANONICAL_TARGET_INVALID' => [4, 1],
        'SITEMAP_URL_NOT_INDEXABLE' => [3, 1],
        'CANONICAL_MISSING' => [3, 1],
        'CANONICAL_RELATIVE' => [2, 1],
        'TITLE_MISSING' => [5, 1],
        'DUPLICATE_TITLE' => [4, 2],
        'TITLE_TOO_LONG' => [2, 1],
        'TITLE_TOO_SHORT' => [2, 1],
        'META_DESCRIPTION_MISSING' => [3, 1],
        'DUPLICATE_META_DESCRIPTION' => [2, 2],
        'META_DESCRIPTION_TOO_LONG' => [1, 1],
        'META_DESCRIPTION_TOO_SHORT' => [1, 1],
        'H1_MISSING' => [4, 1],
        'H1_MULTIPLE' => [2, 1],
        'HTML_LANG_MISSING' => [2, 1],
        'DUPLICATE_CONTENT' => [4, 4],
        'CONTENT_THIN' => [4, 4],
        'ORPHAN_PAGE' => [3, 2],
        'IMAGES_MISSING_ALT' => [2, 2],
        'SCHEMA_JSONLD_SYNTAX_ERROR' => [3, 2],
        'LINK_EMPTY_ANCHOR' => [1, 1],
        'JS_RENDER_DEPENDENT' => [5, 5],
        'SLOW_RESPONSE' => [4, 4],
        'VIEWPORT_MISSING' => [4, 1],
        'MIXED_CONTENT' => [4, 2],
        'HREFLANG_INVALID_CODE' => [4, 1],
        'HREFLANG_NO_RETURN' => [4, 2],
        'HREFLANG_NO_SELF' => [3, 1],
        'SCHEMA_REQUIRED_FIELD_MISSING' => [3, 2],
        'SCHEMA_RECOMMENDED_FIELD_MISSING' => [2, 2],
        'LINK_NOFOLLOW_INTERNAL' => [3, 1],
        'HEADING_HIERARCHY_SKIP' => [2, 1],
        'HEADINGS_MISSING_H2' => [2, 2],
        'IMAGES_MISSING_DIMENSIONS' => [2, 2],
        'OG_MISSING' => [2, 1],
        'OG_IMAGE_MISSING' => [2, 1],
        'TWITTER_CARD_MISSING' => [1, 1],
        'TITLE_EQUALS_H1' => [1, 1],
        'TITLE_MISSING_BRAND' => [1, 1],
        'URL_TOO_LONG' => [1, 4],
        'URL_UPPERCASE_OR_UNDERSCORE' => [1, 4],
        // AI visibility (site-level, category 'ai')
        'AI_SEARCH_BOTS_BLOCKED' => [5, 1],
        'AI_START_PAGE_UNREADABLE' => [5, 4],
        'AI_JS_DEPENDENT_CONTENT' => [4, 5],
        'AI_NOT_HTTPS' => [5, 3],
        'AI_ENTITY_SCHEMA_MISSING' => [4, 2],
        'AI_SITEMAP_MISSING' => [4, 2],
        'AI_LOW_INDEXABILITY' => [4, 2],
        'AI_NO_DIRECT_ANSWER' => [4, 3],
        'AI_NO_QA_STRUCTURE' => [3, 3],
        'AI_SAMEAS_MISSING' => [3, 1],
        'AI_HEADING_STRUCTURE_WEAK' => [3, 2],
        'AI_AUTHOR_MISSING' => [3, 2],
        'AI_DATES_MISSING' => [3, 2],
        'AI_FAQ_SCHEMA_MISSING' => [2, 2],
        'AI_STRUCTURED_DATA_SPARSE' => [2, 3],
        'AI_SCHEMA_INVALID' => [2, 2],
        'AI_NO_LISTS_TABLES' => [2, 3],
        'AI_NO_STATISTICS' => [2, 3],
        'AI_NO_SOURCES' => [2, 3],
        'AI_CONTENT_STALE' => [2, 4],
        'AI_ABOUT_PAGE_MISSING' => [2, 2],
        'AI_CONTACT_PAGE_MISSING' => [2, 1],
        'AI_LLMS_TXT_MISSING_OR_INVALID' => [1, 1],
        'AI_DEEP_PAGES' => [2, 3],
    ];

    /** Fallback for rules not yet in the catalog, by severity */
    private const SEVERITY_IMPACT = ['critical' => 5, 'warning' => 3, 'notice' => 1];

    /**
     * @return array{impact: int, effort: int}
     */
    public static function for(?string $ruleCode, ?string $severity = null): array
    {
        [$impact, $effort] = self::RULES[$ruleCode] ?? [self::SEVERITY_IMPACT[$severity] ?? 3, 3];

        return ['impact' => $impact, 'effort' => $effort];
    }
}
