<?php

namespace App\Modules\Analyzer\Rules;

use Symfony\Component\DomCrawler\Crawler;

final class MixedContentRule implements PageRule
{
    private const RESOURCE_SELECTORS = [
        'img[src]' => 'src',
        'script[src]' => 'src',
        'iframe[src]' => 'src',
        'source[src]' => 'src',
        'video[src]' => 'src',
        'audio[src]' => 'src',
        'embed[src]' => 'src',
        'link[rel~="stylesheet"][href]' => 'href',
    ];

    public function check(PageContext $page): array
    {
        if (parse_url($page->url, PHP_URL_SCHEME) !== 'https') {
            return [];
        }
        $insecure = [];
        foreach (self::RESOURCE_SELECTORS as $selector => $attr) {
            $page->dom->filter($selector)->each(function (Crawler $node) use (&$insecure, $attr) {
                $value = trim((string) $node->attr($attr));
                if (stripos($value, 'http://') === 0) {
                    $insecure[] = ['tag' => $node->nodeName(), 'url' => mb_substr($value, 0, 300)];
                }
            });
        }
        if (! $insecure) {
            return [];
        }

        return [Finding::make('MIXED_CONTENT', 'security', 'warning',
            'Karışık İçerik (HTTPS Sayfada HTTP Kaynak)',
            'HTTPS sayfa, şifrelenmemiş HTTP üzerinden kaynak yüklüyor. Tarayıcılar bu kaynakları engelleyebilir veya "güvenli değil" uyarısı gösterebilir.',
            ['count' => count($insecure), 'resources' => array_slice($insecure, 0, 10)],
            'Kaynak adreslerini https:// ile güncelleyin; HTTPS desteklemeyen kaynakları kendi sunucunuza taşıyın.')];
    }
}
