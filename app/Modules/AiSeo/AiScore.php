<?php

namespace App\Modules\AiSeo;

/**
 * AI visibility score: 5 components × 20 points, no base points. Every point comes from a named check,
 * and every lost point carries a reason and a fix. Checks that score under half become 'ai' findings.
 */
final class AiScore
{
    public const COMPONENTS = [
        'access' => 'Erişim',
        'understanding' => 'Anlaşılabilirlik',
        'citability' => 'Alıntılanabilirlik',
        'trust' => 'Güvenilirlik',
        'discovery' => 'Keşfedilebilirlik',
    ];

    private const TOP_LOSSES = 3;

    /**
     * @param  array  $f  facts gathered by AiVisibilityAuditor (see that class)
     * @return array{score: int, components: array, checks: array}
     */
    public static function calculate(array $f): array
    {
        $checks = self::checks($f);
        $components = [];
        foreach (self::COMPONENTS as $key => $label) {
            $own = array_values(array_filter($checks, fn ($c) => $c['component'] === $key));
            $losses = array_values(array_filter($own, fn ($c) => $c['max'] - $c['earned'] > 0.05));
            usort($losses, fn ($a, $b) => ($b['max'] - $b['earned']) <=> ($a['max'] - $a['earned']));
            $components[$key] = [
                'label' => $label,
                'score' => round(array_sum(array_column($own, 'earned')), 1),
                'max' => 20,
                'losses' => array_map(fn ($c) => [
                    'reason' => $c['reason'],
                    'fix' => $c['fix'],
                    'points' => round($c['max'] - $c['earned'], 1),
                ], array_slice($losses, 0, self::TOP_LOSSES)),
            ];
        }

        return [
            'score' => (int) round(array_sum(array_column($components, 'score'))),
            'components' => $components,
            'checks' => $checks,
        ];
    }

    /**
     * Checks scoring under half of their points, as seo_findings rows (category 'ai', site-level).
     */
    public static function findings(array $checks): array
    {
        $findings = [];
        foreach ($checks as $check) {
            if ($check['earned'] >= $check['max'] / 2) {
                continue;
            }
            $findings[] = [
                'rule_code' => $check['code'],
                'category' => 'ai',
                'severity' => $check['severity'],
                'title' => $check['title'],
                'description' => $check['reason'],
                'evidence' => ['component' => $check['component'], 'earned' => round($check['earned'], 1), 'max' => $check['max']] + $check['evidence'],
                'recommendation' => $check['fix'],
            ];
        }

        return $findings;
    }

    private static function checks(array $f): array
    {
        $pages = max(0, (int) $f['pages']);
        $ratio = fn (int $part, ?int $whole = null) => ($whole ?? $pages) > 0 ? min(1, $part / ($whole ?? $pages)) : 0.0;
        // Target ratios: reaching the target earns full points ("30% of pages" is plenty for Q&A, not every page needs it)
        $toward = fn (float $value, float $target) => min(1, $value / $target);
        $pct = fn (float $value) => (int) round($value * 100).'%';
        $entity = $f['entity']['entity'] ?? null;
        $llms = $f['llms'];

        $searchRatio = $f['robots'] === 'unknown' ? 0.0 : $ratio($f['search_bots_allowed'], $f['search_bots_total']);
        // No crawled pages means nothing was proven readable, so ratios that reward an absence (JS, invalid schema) earn nothing
        $jsReadable = $pages > 0 ? 1 - $ratio($f['js_dependent']) : 0.0;
        $jsRatio = 1 - $jsReadable;
        $entityCore = $entity && $entity['name'] && $entity['url'] && $entity['logo'];
        $sameAs = count($entity['same_as'] ?? []);
        $jsonldRatio = $ratio($f['pages_with_jsonld']);
        $schemaValid = $pages > 0 && $f['pages_with_jsonld'] > 0 ? 1 - $ratio($f['pages_schema_invalid'], $f['pages_with_jsonld']) : 0.0;
        $headingRatio = $ratio($f['pages_good_headings']);
        $questionRatio = $ratio($f['pages_question']);
        $answerRatio = $ratio($f['pages_direct_answer']);
        $listRatio = $ratio($f['pages_list_table']);
        $statsRatio = $ratio($f['pages_statistics']);
        $authorRatio = $ratio($f['content_pages_author'], $f['content_pages']);
        $datedRatio = $ratio($f['content_pages_dated'], $f['content_pages']);
        $freshRatio = $ratio($f['fresh_pages'], $f['dated_pages']);
        $sourceRatio = $ratio($f['pages_with_sources'], $f['content_pages']);
        $llmsPoints = ($llms['found'] ? 2 : 0) + ($llms['found'] && ! $llms['issues'] ? 2 : 0) + ($llms['found'] && ! $llms['broken_links'] ? 1 : 0);
        $indexRatio = $ratio($f['indexable_pages']);
        $shallowRatio = $ratio($f['shallow_pages']);

        return [
            self::check('access', 'AI_SEARCH_BOTS_BLOCKED', 'critical', 10, 10 * $searchRatio, 'AI Arama Botları Engelli',
                $f['robots'] === 'unknown'
                    ? 'robots.txt okunamadı (5xx veya erişilemiyor); AI arama botları siteye erişip erişemediğini bilemiyor ve genelde taramayı erteliyor.'
                    : "AI arama/alıntı botlarının {$f['search_bots_allowed']}/{$f['search_bots_total']} tanesi ana sayfaya erişebiliyor. Engellenen botun ürünü (ör. ChatGPT Search) sitenizi cevaplarında gösteremez.",
                'robots.txt\'de OAI-SearchBot, PerplexityBot, Claude-SearchBot, Googlebot ve Bingbot için Allow verin. Eğitim botlarını (GPTBot, ClaudeBot) ayrıca engelleyebilirsiniz; bu puanı düşürmez.',
                ['blocked' => $f['blocked_search_bots']]),
            self::check('access', 'AI_START_PAGE_UNREADABLE', 'critical', 5, $f['start_page_ok'] ? 5 : 0, 'Ana Sayfa AI Botlarına Okunamıyor',
                'Ana sayfa 200 dönmüyor ya da içeriği ham HTML\'de değil (JavaScript ile oluşuyor). AI botlarının çoğu JavaScript çalıştırmaz.',
                'Ana sayfanın 200 döndüğünden ve içeriğin sunucu tarafında (SSR/prerender) HTML\'e yazıldığından emin olun.', []),
            self::check('access', 'AI_JS_DEPENDENT_CONTENT', 'warning', 5, 5 * $jsReadable, 'İçerik JavaScript\'e Bağımlı',
                "Taranan sayfaların {$pct($jsRatio)} kadarında içerik ham HTML'de yok; AI botları bu sayfaları boş görür.",
                'Sunucu taraflı render (SSR) veya statik ön-render kullanın.', ['js_dependent_pages' => $f['js_dependent']]),

            self::check('understanding', 'AI_ENTITY_SCHEMA_MISSING', 'warning', 6, $entity ? ($entityCore ? 6 : 3) : 0, 'Kurum/Kişi Varlık Şeması Eksik',
                $entity ? 'Organization/Person şeması var ama name, url ve logo alanlarından biri eksik.' : 'Sitede Organization, LocalBusiness veya Person şeması yok; AI sistemleri sitenin kime ait olduğunu çıkaramıyor.',
                'Ana sayfaya name, url, logo, telephone ve sameAs içeren bir Organization (veya LocalBusiness) JSON-LD bloğu ekleyin.', ['entity' => $entity ? $entity['type'] : null]),
            self::check('understanding', 'AI_SAMEAS_MISSING', 'notice', 4, $sameAs >= 2 ? 4 : ($sameAs === 1 ? 2 : 0), 'Varlık Profilleri (sameAs) Eksik',
                "Varlık şemasında {$sameAs} sameAs profili var. sameAs; Wikipedia, Wikidata, LinkedIn ve sosyal profilleri bağlayarak markayı bilgi grafiğindeki doğru varlıkla eşleştirir.",
                'sameAs dizisine Wikipedia/Wikidata (varsa), LinkedIn ve resmi sosyal medya profillerinizi ekleyin.', ['same_as_kinds' => $entity['same_as_kinds'] ?? []]),
            self::check('understanding', 'AI_STRUCTURED_DATA_SPARSE', 'notice', 4, 4 * $jsonldRatio, 'Yapısal Veri Az Sayfada Var',
                "Sayfaların {$pct($jsonldRatio)} kadarında JSON-LD yapısal veri var.",
                'Sayfa türüne uygun şema ekleyin: Article, Product, Service, FAQPage, BreadcrumbList.', ['pages_with_jsonld' => $f['pages_with_jsonld']]),
            self::check('understanding', 'AI_SCHEMA_INVALID', 'notice', 2, 2 * $schemaValid, 'Yapısal Veride Zorunlu Alanlar Eksik',
                $f['pages_with_jsonld'] > 0 ? "JSON-LD içeren {$f['pages_with_jsonld']} sayfanın {$f['pages_schema_invalid']} tanesinde zorunlu alan eksik." : 'Değerlendirilecek JSON-LD yok.',
                'Tarama bulgularındaki SCHEMA_REQUIRED_FIELD_MISSING kayıtlarını düzeltin.', []),
            self::check('understanding', 'AI_HEADING_STRUCTURE_WEAK', 'notice', 4, 4 * $headingRatio, 'Başlık Yapısı Zayıf',
                "Sayfaların yalnızca {$pct($headingRatio)} kadarında tek H1 ve en az bir H2 var. AI sistemleri içeriği başlıklara göre parçalayıp alıntılar.",
                'Her sayfada tek H1 kullanın ve içeriği H2 alt başlıklarıyla bölümleyin.', []),

            self::check('citability', 'AI_NO_QA_STRUCTURE', 'notice', 5, 5 * $toward($questionRatio, 0.3), 'Soru-Cevap Yapısı Yok',
                "Sayfaların {$pct($questionRatio)} kadarında soru biçimli H2/H3 başlık var (hedef: %30). Kullanıcılar AI'a soru sorar; soru başlığı + kısa cevap en kolay alıntılanan biçimdir.",
                'Hizmet ve blog sayfalarına "X nedir?", "Ne kadar sürer?" gibi soru başlıkları ve hemen altına 2-3 cümlelik cevaplar ekleyin.', []),
            self::check('citability', 'AI_NO_DIRECT_ANSWER', 'notice', 5, 5 * $toward($answerRatio, 0.6), 'İlk Paragraf Doğrudan Cevap Vermiyor',
                "Sayfaların {$pct($answerRatio)} kadarında ilk paragraf sayfa konusunu ilk 60 kelimede ele alıyor (hedef: %60).",
                'Her sayfaya konuyu ilk cümlede tanımlayan, tek başına alıntılanabilir bir giriş paragrafı yazın.', []),
            self::check('citability', 'AI_NO_LISTS_TABLES', 'notice', 4, 4 * $toward($listRatio, 0.5), 'Liste ve Tablo Az',
                "Sayfaların {$pct($listRatio)} kadarında içerik içi liste veya tablo var (hedef: %50).",
                'Adımları, özellikleri ve karşılaştırmaları madde listesi veya tablo olarak sunun.', []),
            self::check('citability', 'AI_NO_STATISTICS', 'notice', 3, 3 * $toward($statsRatio, 0.3), 'Somut Veri/İstatistik Az',
                "Sayfaların {$pct($statsRatio)} kadarında yüzde veya sayısal veri geçiyor (hedef: %30). AI cevapları somut rakamları tercih eder.",
                'İddiaları rakamlarla destekleyin (ör. "%35 daha hızlı", "2.000+ müşteri") ve kaynağını belirtin.', []),
            self::check('citability', 'AI_FAQ_SCHEMA_MISSING', 'notice', 3, $f['has_faq_schema'] ? 3 : 0, 'FAQPage Şeması Yok',
                'Sitede FAQPage şeması bulunamadı; soru-cevap içeriği makine tarafından okunabilir işaretlenmemiş.',
                'Sık sorulan sorular bölümlerini FAQPage JSON-LD ile işaretleyin.', []),

            self::check('trust', 'AI_NOT_HTTPS', 'critical', 4, $f['https'] ? 4 : 0, 'Site HTTPS Değil',
                'Site HTTPS üzerinden sunulmuyor; güven sinyali eksik.', 'SSL sertifikası kurup tüm HTTP adreslerini HTTPS\'e 301 ile yönlendirin.', []),
            self::check('trust', 'AI_AUTHOR_MISSING', 'notice', 4, 4 * $toward($authorRatio, 0.5), 'Yazar Bilgisi Eksik',
                "İçerik sayfalarının (300+ kelime) {$pct($authorRatio)} kadarında yazar bilgisi var (hedef: %50).",
                'Makalelere yazar adı (meta author veya Article.author) ve yazar biyografi sayfası ekleyin.', []),
            self::check('trust', 'AI_DATES_MISSING', 'notice', 3, 3 * $toward($datedRatio, 0.5), 'Yayın/Güncelleme Tarihi Eksik',
                "İçerik sayfalarının {$pct($datedRatio)} kadarında yayın veya güncelleme tarihi var (hedef: %50).",
                'Article şemasına datePublished/dateModified ekleyin ve tarihi sayfada <time> ile gösterin.', []),
            self::check('trust', 'AI_CONTENT_STALE', 'notice', 2, 2 * $freshRatio, 'İçerik Güncel Değil',
                $f['dated_pages'] > 0 ? "Tarihli {$f['dated_pages']} sayfanın {$pct($freshRatio)} kadarı son 12 ayda güncellenmiş." : 'Hiçbir sayfada tarih bilgisi olmadığı için güncellik ölçülemedi.',
                'Önemli sayfaları yılda en az bir kez gözden geçirip dateModified\'i güncelleyin.', []),
            self::check('trust', 'AI_NO_SOURCES', 'notice', 3, 3 * $toward($sourceRatio, 0.3), 'Kaynak Gösterilmiyor',
                "İçerik sayfalarının {$pct($sourceRatio)} kadarı metin içinde dış kaynağa link veriyor (hedef: %30).",
                'İstatistik ve iddialar için güvenilir dış kaynaklara (resmi kurum, araştırma) link verin.', []),
            self::check('trust', 'AI_ABOUT_PAGE_MISSING', 'notice', 2, $f['entity']['about_page'] ? 2 : 0, 'Hakkımızda Sayfası Bulunamadı',
                'Taramada Hakkımızda/Kurumsal sayfası bulunamadı.', '"Hakkımızda" sayfası oluşturup menüden link verin.', []),
            self::check('trust', 'AI_CONTACT_PAGE_MISSING', 'notice', 2, $f['entity']['contact_page'] ? 2 : 0, 'İletişim Sayfası Bulunamadı',
                'Taramada İletişim sayfası bulunamadı.', 'Adres, telefon ve e-posta içeren bir "İletişim" sayfası oluşturun.', []),

            self::check('discovery', 'AI_SITEMAP_MISSING', 'warning', 5, $f['sitemap'] ? 5 : 0, 'Sitemap Bulunamadı',
                'robots.txt\'de Sitemap satırı yok ve /sitemap.xml erişilemiyor.', 'sitemap.xml oluşturup robots.txt\'ye "Sitemap: https://alanadi/sitemap.xml" satırını ekleyin.', []),
            self::check('discovery', 'AI_LLMS_TXT_MISSING_OR_INVALID', 'notice', 5, $llmsPoints, 'llms.txt Eksik veya Hatalı',
                $llms['found']
                    ? 'llms.txt var ama sorunlu: '.implode(' ', array_merge($llms['issues'], $llms['broken_links'] ? [count($llms['broken_links']).' link çalışmıyor.'] : []))
                    : 'Sitede /llms.txt yok. Bu dosya, AI sistemlerine sitenin en önemli sayfalarını özetler (henüz yaygın bir standart değildir, düşük maliyetli bir işarettir).',
                'Bu sayfadaki oluşturucuyla gerçek sayfalarınızdan llms.txt üretip sitenizin köküne yükleyin.', ['issues' => $llms['issues'], 'broken_links' => $llms['broken_links']]),
            self::check('discovery', 'AI_LOW_INDEXABILITY', 'warning', 5, 5 * $indexRatio, 'İndekslenebilir Sayfa Oranı Düşük',
                "Taranan HTML sayfalarının {$pct($indexRatio)} kadarı indekslenebilir (noindex değil).",
                'Görünmesi gereken sayfalardan noindex\'i kaldırın; gereksiz sayfaları iç linklerden çıkarın.', []),
            self::check('discovery', 'AI_DEEP_PAGES', 'notice', 5, 5 * $shallowRatio, 'Sayfalar Çok Derinde',
                "Sayfaların {$pct($shallowRatio)} kadarı ana sayfadan en fazla 3 tıkta ulaşılabiliyor.",
                'Önemli sayfalara ana sayfa, menü veya hub sayfalarından link vererek tıklama derinliğini azaltın.', []),
        ];
    }

    private static function check(string $component, string $code, string $severity, int $max, float $earned, string $title, string $reason, string $fix, array $evidence): array
    {
        return compact('component', 'code', 'severity', 'max', 'title', 'reason', 'fix', 'evidence') + ['earned' => round(max(0, min($max, $earned)), 2)];
    }
}
