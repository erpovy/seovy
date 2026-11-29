<?php

namespace App\Modules\Analyzer\Rules;

/**
 * Basic required/recommended field checks for common schema.org types.
 * Passing this does not guarantee a Google rich result; it only catches missing core fields.
 */
final class SchemaRule implements PageRule
{
    /** type => [required, recommended]; "a|b" means at least one of them */
    private const FIELDS = [
        'Organization' => [['name'], ['url', 'logo', 'sameAs']],
        'LocalBusiness' => [['name', 'address'], ['telephone', 'openingHoursSpecification|openingHours', 'geo', 'url']],
        'Article' => [['headline'], ['image', 'datePublished', 'author']],
        'NewsArticle' => [['headline'], ['image', 'datePublished', 'author']],
        'BlogPosting' => [['headline'], ['image', 'datePublished', 'author']],
        'Product' => [['name', 'offers|review|aggregateRating'], ['image', 'description', 'brand']],
        'FAQPage' => [['mainEntity'], []],
        'BreadcrumbList' => [['itemListElement'], []],
        'WebSite' => [['name'], ['url']],
    ];

    public function check(PageContext $page): array
    {
        $required = [];
        $recommended = [];
        foreach ($this->entities($page->page['jsonld'] ?? []) as $node) {
            foreach ((array) $node['@type'] as $type) {
                if (! is_string($type) || ! isset(self::FIELDS[$type])) {
                    continue;
                }
                [$req, $rec] = self::FIELDS[$type];
                if ($missing = $this->missing($node, $req)) {
                    $required[] = ['type' => $type, 'missing' => $missing];
                }
                if ($missing = $this->missing($node, $rec)) {
                    $recommended[] = ['type' => $type, 'missing' => $missing];
                }
            }
        }

        $findings = [];
        if ($required) {
            $findings[] = Finding::make('SCHEMA_REQUIRED_FIELD_MISSING', 'indexability', 'warning',
                'Yapısal Veride Zorunlu Alan Eksik',
                'JSON-LD bloklarında şema türünün temel zorunlu alanları eksik. Arama motorları ve AI sistemleri bu varlığı doğru yorumlayamaz.',
                ['entities' => array_slice($required, 0, 10)],
                'Eksik alanları ekleyin ve Google Zengin Sonuçlar Testi ile doğrulayın.');
        }
        if ($recommended) {
            $findings[] = Finding::make('SCHEMA_RECOMMENDED_FIELD_MISSING', 'indexability', 'notice',
                'Yapısal Veride Önerilen Alan Eksik',
                'JSON-LD bloklarında önerilen alanlar eksik. Bu alanlar varlığın daha zengin ve güvenilir anlaşılmasını sağlar.',
                ['entities' => array_slice($recommended, 0, 10)],
                'Önerilen alanları (ör. logo, sameAs, image, datePublished) ekleyin.');
        }

        return $findings;
    }

    /**
     * Top-level entities and @graph members; nested objects are usually references (author, publisher), not entities to validate.
     */
    private function entities(array $blocks): array
    {
        $entities = [];
        foreach ($blocks as $block) {
            $items = array_is_list($block) ? $block : [$block];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (isset($item['@type'])) {
                    $entities[] = $item;
                }
                foreach (is_array($item['@graph'] ?? null) ? $item['@graph'] : [] as $member) {
                    if (is_array($member) && isset($member['@type'])) {
                        $entities[] = $member;
                    }
                }
            }
        }

        return $entities;
    }

    private function missing(array $node, array $fields): array
    {
        return array_values(array_filter($fields, function (string $field) use ($node) {
            foreach (explode('|', $field) as $alternative) {
                $value = $node[$alternative] ?? null;
                if ($value !== null && $value !== '' && $value !== []) {
                    return false;
                }
            }

            return true;
        }));
    }
}
