<?php

namespace App\Modules\Analyzer\Rules;

final class JsRenderRule implements PageRule
{
    private const MAX_WORDS = 50;

    private const MIN_SCRIPTS = 3;

    public function check(PageContext $page): array
    {
        $words = (int) ($page->page['word_count'] ?? 0);
        $scripts = $page->dom->filter('script[src]')->count();
        $appRoot = $page->dom->filter('#root, #app, #__next, #__nuxt, app-root')->count() > 0;
        if ($words >= self::MAX_WORDS || ($scripts < self::MIN_SCRIPTS && ! $appRoot)) {
            return [];
        }

        return [Finding::make('JS_RENDER_DEPENDENT', 'indexability', 'warning',
            'İçerik JavaScript ile Oluşturuluyor Olabilir',
            "Ham HTML'de yalnızca {$words} kelime var ama sayfa {$scripts} harici script yüklüyor. Çoğu AI tarayıcısı JavaScript çalıştırmaz; içerik onlara boş görünebilir.",
            ['word_count' => $words, 'script_count' => $scripts, 'app_root' => $appRoot],
            'Sunucu taraflı render (SSR) veya statik ön-render (prerender) kullanarak içeriği ham HTML\'de sunun.')];
    }
}
