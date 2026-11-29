<?php

namespace App\Modules\Analyzer\Rules;

use App\Modules\Crawler\UrlNormalizer;

final class HreflangRule implements PageRule
{
    // ISO 639 language, optional ISO 15924 script, optional ISO 3166-1 region or UN M.49 code
    private const CODE_PATTERN = '/^(x-default|[a-z]{2,3}(-[a-z]{4})?(-([a-z]{2}|\d{3}))?)$/';

    public function check(PageContext $page): array
    {
        $entries = $page->page['hreflang'] ?? [];
        if (! $entries) {
            return [];
        }
        $findings = [];

        // "uk" is Ukrainian, not the United Kingdom (GB): the most common hreflang mistake
        $invalid = array_values(array_filter($entries, fn (array $e) => ! preg_match(self::CODE_PATTERN, $e['lang']) || str_ends_with($e['lang'], '-uk')));
        if ($invalid) {
            $findings[] = Finding::make('HREFLANG_INVALID_CODE', 'indexability', 'warning',
                'Geçersiz hreflang Dil Kodu',
                'hreflang değerlerinden bazıları geçerli ISO dil/bölge kodu değil. Google geçersiz kodlu alternatifleri yok sayar.',
                ['invalid' => array_slice($invalid, 0, 10)],
                'Kodları "tr", "en-GB", "de-AT" veya "x-default" biçiminde düzeltin (ör. "en-UK" yerine "en-GB").');
        }

        $selfHash = UrlNormalizer::getHash($page->url);
        $hasSelf = false;
        foreach ($entries as $entry) {
            $resolved = UrlNormalizer::resolveRelativeUrl($page->url, $entry['href']);
            if ($resolved && UrlNormalizer::getHash($resolved) === $selfHash) {
                $hasSelf = true;
                break;
            }
        }
        if (! $hasSelf) {
            $findings[] = Finding::make('HREFLANG_NO_SELF', 'indexability', 'warning',
                'hreflang Kendi Sayfasını İçermiyor',
                'Sayfa alternatif dil sürümlerini listeliyor ama kendisini listede göstermiyor. hreflang kümesi her sürümde kendine referans içermelidir.',
                ['url' => $page->url, 'hreflang' => array_slice($entries, 0, 10)],
                'hreflang listesine bu sayfanın kendi URL\'sini, kendi dil koduyla ekleyin.');
        }

        return $findings;
    }
}
