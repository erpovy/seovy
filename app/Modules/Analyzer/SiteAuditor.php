<?php

namespace App\Modules\Analyzer;

use App\Modules\Crawler\UrlNormalizer;

/**
 * Site-wide rules that need every crawled page: link graph, duplicates, canonical targets, sitemap consistency.
 * Pure: takes in-memory crawl state, returns inlink counts and findings keyed by page hash.
 */
class SiteAuditor
{
    private const EVIDENCE_LIMIT = 20;

    /**
     * @param  array<string, array{url: string, status: int, indexable: bool, html: bool, title: ?string, meta: ?string, content_hash: ?string, canonical: ?string, hreflang?: string[]}>  $pages  keyed by final URL hash
     * @param  array<string, string[]>  $links  source page hash => internal target URLs
     * @param  array<string, string>  $redirects  requested URL hash => final URL hash
     * @param  array<string, string>  $sitemapUrls  URL hash => URL
     * @param  bool  $complete  every queued URL was crawled (no max_pages cut-off), so missing inlinks are real
     * @return array{inlinks: array<string, int>, findings: array<int, array{page: ?string, finding: array}>}
     */
    public function audit(array $pages, array $links, array $redirects, array $sitemapUrls, bool $complete, ?string $startHash = null): array
    {
        $resolve = fn (string $hash) => $redirects[$hash] ?? $hash;
        $findings = [];
        $inlinks = array_fill_keys(array_keys($pages), 0);

        // Link graph: inlinks and broken internal links
        foreach ($links as $sourceHash => $targets) {
            $broken = [];
            $counted = [];
            foreach ($targets as $targetUrl) {
                $targetHash = $resolve(UrlNormalizer::getHash($targetUrl));
                if (! isset($pages[$targetHash]) || $targetHash === $sourceHash || isset($counted[$targetHash])) {
                    continue;
                }
                $counted[$targetHash] = true;
                $inlinks[$targetHash]++;
                $status = $pages[$targetHash]['status'];
                if ($status === 0 || $status >= 400) {
                    $broken[] = ['url' => $targetUrl, 'status_code' => $status];
                }
            }
            if ($broken) {
                $count = count($broken);
                $findings[] = ['page' => $sourceHash, 'finding' => [
                    'rule_code' => 'BROKEN_INTERNAL_LINK',
                    'category' => 'links',
                    'severity' => 'warning',
                    'title' => "Kırık İç Bağlantı ({$count})",
                    'description' => 'Bu sayfa hata döndüren (4xx/5xx) veya erişilemeyen iç sayfalara bağlantı veriyor. Kullanıcılar çıkmaza giriyor, tarama bütçesi boşa harcanıyor.',
                    'evidence' => ['broken_links' => array_slice($broken, 0, self::EVIDENCE_LIMIT)],
                    'recommendation' => 'Bağlantıları çalışan sayfalara güncelleyin veya kaldırın; taşınan içerik için 301 yönlendirmesi tanımlayın.',
                ]];
            }
        }

        // Orphans are only knowable when the whole site was crawled
        if ($complete) {
            $startHash = $startHash !== null ? $resolve($startHash) : null;
            foreach ($sitemapUrls as $hash => $url) {
                $hash = $resolve($hash);
                $page = $pages[$hash] ?? null;
                if ($page && $hash !== $startHash && $inlinks[$hash] === 0 && $page['status'] === 200 && $page['indexable']) {
                    $findings[] = ['page' => $hash, 'finding' => [
                        'rule_code' => 'ORPHAN_PAGE',
                        'category' => 'links',
                        'severity' => 'warning',
                        'title' => 'Yetim Sayfa (İç Bağlantı Yok)',
                        'description' => 'Sayfa sitemap\'te var ama sitedeki hiçbir taranan sayfadan bağlantı almıyor. Arama motorları bu sayfaya düşük önem verir.',
                        'evidence' => ['url' => $page['url']],
                        'recommendation' => 'Sayfaya ilgili kategori, menü veya içerik sayfalarından iç bağlantı verin; gereksizse sitemap\'ten çıkarın.',
                    ]];
                }
            }
        }

        // Duplicates among indexable HTML pages that do not canonicalize elsewhere
        $candidates = array_filter($pages, fn (array $page, string $hash) => $page['html'] && $page['status'] === 200 && $page['indexable']
            && ($page['canonical'] === null || ! preg_match('/^https?:\/\//i', $page['canonical']) || UrlNormalizer::getHash($page['canonical']) === $hash),
            ARRAY_FILTER_USE_BOTH);
        $rules = [
            'title' => ['DUPLICATE_TITLE', 'meta', 'warning', 'Kopya Başlık (Title)', 'Aynı <title> birden fazla sayfada kullanılıyor. Arama motorları hangi sayfanın sıralanacağını ayırt edemez.', 'Her sayfaya içeriğini anlatan benzersiz bir başlık yazın.'],
            'meta' => ['DUPLICATE_META_DESCRIPTION', 'meta', 'notice', 'Kopya Meta Açıklama', 'Aynı meta description birden fazla sayfada kullanılıyor; arama sonuçlarında sayfalar birbirinden ayırt edilemez.', 'Her sayfa için benzersiz ve sayfaya özgü bir açıklama yazın.'],
            'content_hash' => ['DUPLICATE_CONTENT', 'content', 'warning', 'Kopya İçerik', 'Sayfanın HTML içeriği başka sayfalarla birebir aynı. Kopya sayfalar sıralama sinyallerini böler.', 'Kopyaları kaldırın, 301 ile birleştirin veya tercih edilen sürüme canonical verin.'],
        ];
        foreach ($rules as $field => [$code, $category, $severity, $title, $description, $recommendation]) {
            $groups = [];
            foreach ($candidates as $hash => $page) {
                $value = trim((string) $page[$field]);
                if ($value !== '') {
                    $groups[mb_strtolower($value)][] = $hash;
                }
            }
            foreach ($groups as $hashes) {
                if (count($hashes) < 2) {
                    continue;
                }
                foreach ($hashes as $hash) {
                    $others = array_map(fn ($other) => $pages[$other]['url'], array_values(array_diff($hashes, [$hash])));
                    $findings[] = ['page' => $hash, 'finding' => [
                        'rule_code' => $code,
                        'category' => $category,
                        'severity' => $severity,
                        'title' => $title,
                        'description' => $description,
                        'evidence' => ['duplicate_count' => count($hashes), 'other_urls' => array_slice($others, 0, self::EVIDENCE_LIMIT)],
                        'recommendation' => $recommendation,
                    ]];
                }
            }
        }

        // Canonical must point to a live, indexable, non-redirecting page
        foreach ($pages as $hash => $page) {
            if ($page['canonical'] === null || ! preg_match('/^https?:\/\//i', $page['canonical'])) {
                continue;
            }
            $requested = UrlNormalizer::getHash($page['canonical']);
            $target = $resolve($requested);
            if ($target === $hash && $requested === $hash) {
                continue;
            }
            $targetPage = $pages[$target] ?? null;
            $problem = match (true) {
                $targetPage === null => null,
                $requested !== $target => 'redirect',
                $targetPage['status'] !== 200 => 'status_'.$targetPage['status'],
                ! $targetPage['indexable'] => 'noindex',
                default => null,
            };
            if ($problem) {
                $findings[] = ['page' => $hash, 'finding' => [
                    'rule_code' => 'CANONICAL_TARGET_INVALID',
                    'category' => 'indexability',
                    'severity' => 'warning',
                    'title' => 'Canonical Hedefi Geçersiz',
                    'description' => 'Canonical etiketi yönlenen, hata döndüren veya noindex olan bir sayfayı gösteriyor. Arama motorları bu canonical\'ı yok sayabilir.',
                    'evidence' => ['canonical' => $page['canonical'], 'problem' => $problem],
                    'recommendation' => 'Canonical\'ı 200 dönen, indekslenebilir nihai URL\'ye güncelleyin.',
                ]];
            }
        }

        // Sitemap should list only final, indexable 200 URLs
        foreach ($sitemapUrls as $requested => $url) {
            $target = $resolve($requested);
            $page = $pages[$target] ?? null;
            $problem = match (true) {
                $page === null => null,
                $requested !== $target => 'redirect',
                $page['status'] !== 200 => 'status_'.$page['status'],
                ! $page['indexable'] => 'noindex',
                default => null,
            };
            if ($problem) {
                $findings[] = ['page' => $target, 'finding' => [
                    'rule_code' => 'SITEMAP_URL_NOT_INDEXABLE',
                    'category' => 'indexability',
                    'severity' => 'warning',
                    'title' => 'Sitemap\'te İndekslenemeyen URL',
                    'description' => 'Sitemap\'teki bu URL yönleniyor, hata döndürüyor veya noindex. Sitemap yalnızca indekslenmesi istenen nihai URL\'leri içermelidir.',
                    'evidence' => ['sitemap_url' => $url, 'problem' => $problem],
                    'recommendation' => 'URL\'yi sitemap\'ten çıkarın veya nihai, indekslenebilir adresiyle değiştirin.',
                ]];
            }
        }

        // hreflang must be reciprocal: if A lists B as an alternate, B must list A back
        foreach ($pages as $hash => $page) {
            $missingReturn = [];
            foreach ($page['hreflang'] ?? [] as $alternateUrl) {
                $target = $resolve(UrlNormalizer::getHash($alternateUrl));
                $targetPage = $pages[$target] ?? null;
                if ($target === $hash || ! $targetPage || $targetPage['status'] !== 200) {
                    continue;
                }
                $returnHashes = array_map(fn (string $url) => $resolve(UrlNormalizer::getHash($url)), $targetPage['hreflang'] ?? []);
                if (! in_array($hash, $returnHashes, true)) {
                    $missingReturn[] = $targetPage['url'];
                }
            }
            if ($missingReturn) {
                $findings[] = ['page' => $hash, 'finding' => [
                    'rule_code' => 'HREFLANG_NO_RETURN',
                    'category' => 'indexability',
                    'severity' => 'warning',
                    'title' => 'hreflang Geri Dönüş Bağlantısı Yok',
                    'description' => 'Bu sayfanın alternatif olarak gösterdiği dil sürümleri bu sayfaya geri hreflang vermiyor. Google karşılıklı olmayan hreflang çiftlerini yok sayar.',
                    'evidence' => ['alternates_without_return' => array_slice(array_values(array_unique($missingReturn)), 0, self::EVIDENCE_LIMIT)],
                    'recommendation' => 'Her dil sürümüne, kümedeki tüm sürümleri (kendisi dahil) listeleyen aynı hreflang setini ekleyin.',
                ]];
            }
        }

        return ['inlinks' => $inlinks, 'findings' => $findings];
    }
}
