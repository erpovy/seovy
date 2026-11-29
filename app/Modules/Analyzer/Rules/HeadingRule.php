<?php

namespace App\Modules\Analyzer\Rules;

use Symfony\Component\DomCrawler\Crawler;

final class HeadingRule implements PageRule
{
    private const LONG_CONTENT_WORDS = 300;

    private const MAX_EVIDENCE = 5;

    public function check(PageContext $page): array
    {
        $findings = [];

        // Document order matters: a skip is a jump of more than one level below the previous heading
        $skips = [];
        $previous = 1;
        $page->dom->filterXPath('//h1|//h2|//h3|//h4|//h5|//h6')->each(function (Crawler $node) use (&$skips, &$previous) {
            $level = (int) substr($node->nodeName(), 1);
            if ($level > $previous + 1 && count($skips) < self::MAX_EVIDENCE) {
                $skips[] = ['from' => 'h'.$previous, 'to' => 'h'.$level, 'text' => mb_substr(trim($node->text('')), 0, 120)];
            }
            $previous = $level;
        });
        if ($skips) {
            $findings[] = Finding::make('HEADING_HIERARCHY_SKIP', 'content', 'notice',
                'Başlık Hiyerarşisinde Atlama',
                'Başlık seviyeleri sırayla ilerlemiyor (ör. H2 olmadan H4). Arama motorları ve AI sistemleri içerik yapısını başlıklardan çıkarır.',
                ['skips' => $skips],
                'Başlıkları H1 → H2 → H3 sırasıyla, seviye atlamadan kullanın.');
        }

        $words = (int) ($page->page['word_count'] ?? 0);
        if ($words >= self::LONG_CONTENT_WORDS && empty($page->page['headings']['h2'] ?? [])) {
            $findings[] = Finding::make('HEADINGS_MISSING_H2', 'content', 'notice',
                'Uzun İçerikte H2 Alt Başlığı Yok',
                "Sayfada {$words} kelime var ama hiç H2 alt başlığı yok. Bölümlenmemiş metin hem okunması hem de alıntılanması zor bir içeriktir.",
                ['word_count' => $words],
                'İçeriği konu başlıklarına bölün ve her bölümü açıklayıcı bir H2 ile başlatın.');
        }

        return $findings;
    }
}
