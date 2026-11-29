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
