<?php

namespace App\Modules\Analyzer\Rules;

final class UrlFormatRule implements PageRule
{
    private const MAX_URL_LENGTH = 115;

    public function check(PageContext $page): array
    {
        $findings = [];
        $length = strlen($page->url);
        if ($length > self::MAX_URL_LENGTH) {
            $findings[] = Finding::make('URL_TOO_LONG', 'crawlability', 'notice',
                "URL Çok Uzun ({$length} Karakter)",
                'URL '.self::MAX_URL_LENGTH.' karakteri aşıyor. Uzun URL\'ler paylaşımda kesilir ve konuyu net anlatmaz.',
                ['url' => $page->url, 'length' => $length],
                'URL\'yi konuyu anlatan 3-5 kelimelik kısa bir yola indirin ve eski adresten 301 verin.');
        }

        // Percent-escapes (%C3%BC) are legitimately uppercase, so ignore them
        $path = preg_replace('/%[0-9A-Fa-f]{2}/', '', (string) parse_url($page->url, PHP_URL_PATH));
        if (preg_match('/[A-Z_]/', $path)) {
            $findings[] = Finding::make('URL_UPPERCASE_OR_UNDERSCORE', 'crawlability', 'notice',
                'URL\'de Büyük Harf veya Alt Çizgi',
                'URL yolu büyük harf veya alt çizgi (_) içeriyor. Büyük/küçük harf farklı URL sayılır (kopya riski); alt çizgi kelime ayırıcı olarak algılanmaz.',
                ['url' => $page->url],
                'Küçük harf ve tire (-) kullanan URL yapısına geçin; eski adresleri 301 ile yönlendirin.');
        }

        return $findings;
    }
}
