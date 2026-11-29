<?php

namespace App\Modules\AiSeo;

use App\Models\CrawledPage;

/**
 * llms.txt (llmstxt.org) format check and a generator built from real crawled pages.
 */
final class LlmsTxt
{
    public const MAX_RECOMMENDED_BYTES = 100000;

    private const MAX_GENERATED_PAGES = 20;

    /**
     * @return array{size_bytes: int, has_h1: bool, has_summary: bool, sections: int, links: string[], issues: string[]}
     */
    public static function validate(string $content): array
    {
        $lines = preg_split('/\R/u', trim($content));
        $firstContent = collect($lines)->first(fn ($line) => trim($line) !== '') ?? '';
        preg_match_all('/\[[^\]]*\]\((https?:\/\/[^)\s]+)\)/u', $content, $m);
        $result = [
            'size_bytes' => strlen($content),
            'has_h1' => (bool) preg_match('/^#\s+\S/u', $firstContent),
            'has_summary' => (bool) preg_grep('/^>\s+\S/u', $lines),
            'sections' => count(preg_grep('/^##\s+\S/u', $lines)),
            'links' => array_values(array_unique($m[1])),
        ];

        $issues = [];
        if (! $result['has_h1']) {
            $issues[] = 'Dosya "# Site Adı" biçiminde bir H1 ile başlamıyor.';
        }
        if (! $result['has_summary']) {
            $issues[] = '"> " ile başlayan kısa site özeti yok.';
        }
        if ($result['sections'] === 0) {
            $issues[] = '"## " ile başlayan bölüm başlığı yok.';
        }
        if (! $result['links']) {
            $issues[] = '[Başlık](https://...) biçiminde sayfa linki yok.';
        }
        if ($result['size_bytes'] > self::MAX_RECOMMENDED_BYTES) {
            $issues[] = 'Dosya 100 KB\'tan büyük; ayrıntılar llms-full.txt dosyasına taşınmalı.';
        }

        return $result + ['issues' => $issues];
    }

    /**
     * The most linked-to indexable pages of a crawl: what llms.txt should point AI systems to.
     *
     * @return array<int, array{url: string, title: string, meta_description: ?string, text_excerpt: ?string}>
     */
    public static function importantPages(?int $crawlId): array
    {
        if ($crawlId === null) {
            return [];
        }

        return CrawledPage::where('crawl_id', $crawlId)
            ->where('status_code', 200)->where('is_indexable', true)->whereNotNull('title')->where('title', '!=', '')
            ->orderByDesc('inlinks_count')->orderBy('depth')
            ->limit(self::MAX_GENERATED_PAGES)
            ->get(['url', 'title', 'meta_description', 'text_excerpt'])
            ->toArray();
    }

    /**
     * @param  iterable<array{url: string, title: ?string, meta_description: ?string}>  $pages  most important first
     */
    public static function generate(string $siteName, string $summary, iterable $pages): string
    {
        $lines = ["# {$siteName}", '', '> '.self::oneLine($summary), '', '## Önemli Sayfalar', ''];
        $count = 0;
        foreach ($pages as $page) {
            if ($count++ >= self::MAX_GENERATED_PAGES) {
                break;
            }
            $title = self::oneLine($page['title'] ?: $page['url']);
            $description = self::oneLine((string) ($page['meta_description'] ?? ''));
            $lines[] = "- [{$title}]({$page['url']})".($description !== '' ? ": {$description}" : '');
        }

        return implode("\n", $lines)."\n";
    }

    private static function oneLine(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(['[', ']'], ['(', ')'], $value)) ?? $value);
    }
}
