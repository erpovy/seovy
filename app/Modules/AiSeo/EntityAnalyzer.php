<?php

namespace App\Modules\AiSeo;

use App\Modules\Analyzer\AiSignals;

/**
 * How clearly the site tells machines who it is: the main Organization/LocalBusiness/Person entity,
 * its sameAs profiles, phone (NAP) consistency across pages, and About/Contact pages.
 */
final class EntityAnalyzer
{
    private const ENTITY_TYPES = ['Organization', 'Corporation', 'LocalBusiness', 'ProfessionalService', 'Store', 'Restaurant',
        'MedicalOrganization', 'EducationalOrganization', 'NGO', 'OnlineBusiness', 'Person'];

    private const SAME_AS_KINDS = [
        'wikipedia' => 'wikipedia.org',
        'wikidata' => 'wikidata.org',
        'linkedin' => 'linkedin.com',
        'social' => '/(facebook|instagram|x|twitter|youtube|tiktok)\.com/',
    ];

    private const ABOUT_PATTERN = '/(hakkimizda|hakkinda|kurumsal|biz-kimiz|about)/i';

    private const CONTACT_PATTERN = '/(iletisim|contact|bize-ulasin)/i';

    /**
     * @param  iterable<array{url: string, jsonld: ?array}>  $pages
     * @return array{entity: ?array, phones: string[], nap_consistent: bool, about_page: ?string, contact_page: ?string}
     */
    public static function analyze(iterable $pages): array
    {
        $best = null;
        $phones = [];
        $about = null;
        $contact = null;

        foreach ($pages as $page) {
            $path = (string) parse_url($page['url'], PHP_URL_PATH);
            $about ??= preg_match(self::ABOUT_PATTERN, $path) ? $page['url'] : null;
            $contact ??= preg_match(self::CONTACT_PATTERN, $path) ? $page['url'] : null;

            foreach (AiSignals::entities($page['jsonld'] ?? []) as $node) {
                if (! array_intersect((array) ($node['@type'] ?? []), self::ENTITY_TYPES)) {
                    continue;
                }
                if (is_string($node['telephone'] ?? null)) {
                    $phones[preg_replace('/\D/', '', $node['telephone'])] = $node['telephone'];
                }
                $entity = self::describe($node);
                // Keep the most complete declaration (homepage usually has the full one)
                if (! $best || $entity['completeness'] > $best['completeness']) {
                    $best = $entity;
                }
            }
        }
        unset($phones['']);

        return [
            'entity' => $best,
            'phones' => array_values($phones),
            'nap_consistent' => count($phones) <= 1,
            'about_page' => $about,
            'contact_page' => $contact,
        ];
    }

    private static function describe(array $node): array
    {
        $sameAs = array_values(array_filter((array) ($node['sameAs'] ?? []), 'is_string'));
        $kinds = [];
        foreach (self::SAME_AS_KINDS as $kind => $needle) {
            foreach ($sameAs as $url) {
                $host = strtolower((string) parse_url($url, PHP_URL_HOST));
                if (str_starts_with($needle, '/') ? preg_match($needle, $host) : str_contains($host, $needle)) {
                    $kinds[] = $kind;
                    break;
                }
            }
        }
        $logo = $node['logo'] ?? null;
        $entity = [
            'type' => implode(', ', array_filter((array) $node['@type'], 'is_string')),
            'name' => is_string($node['name'] ?? null) ? $node['name'] : null,
            'url' => is_string($node['url'] ?? null) ? $node['url'] : null,
            'logo' => is_array($logo) ? ($logo['url'] ?? null) : (is_string($logo) ? $logo : null),
            'same_as' => array_slice($sameAs, 0, 20),
            'same_as_kinds' => $kinds,
        ];
        $entity['completeness'] = count(array_filter([$entity['name'], $entity['url'], $entity['logo']])) + count($sameAs);

        return $entity;
    }
}
