<?php

namespace App\Modules\Analyzer;

/**
 * Copy-paste fix examples per rule, shown next to the finding's recommendation.
 * Placeholders are in CAPS (SITE, PAGE-URL, ...); rules without a code-level fix have no entry.
 */
final class FixGuide
{
    private const GUIDES = [
        'TITLE_MISSING' => ['html', '<title>Ana Konu - Detay | MARKA</title>'],
        'TITLE_TOO_SHORT' => ['html', '<title>Ana Konu - Açıklayıcı Detay | MARKA</title>'],
        'TITLE_TOO_LONG' => ['html', "<!-- 60 karakterin altında, önemli kelime başta -->\n<title>Ana Konu - Kısa Detay | MARKA</title>"],
        'TITLE_MISSING_BRAND' => ['html', '<title>Sayfa Konusu | MARKA</title>'],
        'META_DESCRIPTION_MISSING' => ['html', '<meta name="description" content="Sayfanın ne sunduğunu anlatan, harekete geçiren 120-155 karakterlik özet.">'],
        'META_DESCRIPTION_TOO_SHORT' => ['html', '<meta name="description" content="Sayfanın ne sunduğunu anlatan, harekete geçiren 120-155 karakterlik özet.">'],
        'META_DESCRIPTION_TOO_LONG' => ['html', '<meta name="description" content="155 karakteri aşmayan, en önemli bilgiyi başta veren özet.">'],
        'H1_MISSING' => ['html', '<h1>Sayfanın Ana Konusu</h1>'],
        'H1_MULTIPLE' => ['html', "<h1>Sayfanın Ana Konusu</h1>\n<!-- diğer H1'ler alt başlık olur -->\n<h2>Alt Bölüm</h2>"],
        'HEADING_HIERARCHY_SKIP' => ['html', "<h1>Ana Konu</h1>\n<h2>Bölüm</h2>\n<h3>Alt bölüm</h3> <!-- H2'den H4'e atlamayın -->"],
        'HEADINGS_MISSING_H2' => ['html', "<h1>Ana Konu</h1>\n<h2>Birinci Bölüm</h2>\n<p>...</p>\n<h2>İkinci Bölüm</h2>\n<p>...</p>"],
        'CANONICAL_MISSING' => ['html', '<link rel="canonical" href="https://SITE/PAGE-URL">'],
        'CANONICAL_RELATIVE' => ['html', '<link rel="canonical" href="https://SITE/PAGE-URL"> <!-- tam (mutlak) adres -->'],
        'CANONICAL_TARGET_INVALID' => ['html', '<link rel="canonical" href="https://SITE/200-DONEN-NIHAI-URL">'],
        'ROBOTS_NOINDEX' => ['html', "<!-- sayfa Google'da çıkmalıysa noindex'i kaldırın -->\n<meta name=\"robots\" content=\"index, follow\">"],
        'HTML_LANG_MISSING' => ['html', '<html lang="tr">'],
        'VIEWPORT_MISSING' => ['html', '<meta name="viewport" content="width=device-width, initial-scale=1">'],
        'IMAGES_MISSING_ALT' => ['html', '<img src="/urun.jpg" alt="Görselin neyi gösterdiğini anlatan kısa metin">'],
        'IMAGES_MISSING_DIMENSIONS' => ['html', '<img src="/urun.jpg" alt="..." width="800" height="600" loading="lazy">'],
        'LINK_EMPTY_ANCHOR' => ['html', '<a href="/hizmetler">Hizmetlerimizi inceleyin</a>'],
        'LINK_NOFOLLOW_INTERNAL' => ['html', '<a href="/fiyatlar">Fiyatlar</a> <!-- iç linkte rel="nofollow" kullanmayın -->'],
        'MIXED_CONTENT' => ['html', "<img src=\"https://cdn.SITE/gorsel.jpg\" alt=\"...\">\n<script src=\"https://cdn.SITE/app.js\" defer></script>"],
        'OG_MISSING' => ['html', "<meta property=\"og:title\" content=\"Sayfa Başlığı\">\n<meta property=\"og:description\" content=\"Kısa açıklama\">\n<meta property=\"og:image\" content=\"https://SITE/paylasim-1200x630.jpg\">\n<meta property=\"og:url\" content=\"https://SITE/PAGE-URL\">\n<meta property=\"og:type\" content=\"website\">"],
        'OG_IMAGE_MISSING' => ['html', '<meta property="og:image" content="https://SITE/paylasim-1200x630.jpg">'],
        'TWITTER_CARD_MISSING' => ['html', '<meta name="twitter:card" content="summary_large_image">'],
        'HREFLANG_INVALID_CODE' => ['html', "<link rel=\"alternate\" hreflang=\"tr\" href=\"https://SITE/\">\n<link rel=\"alternate\" hreflang=\"en-GB\" href=\"https://SITE/en/\">\n<link rel=\"alternate\" hreflang=\"x-default\" href=\"https://SITE/\">"],
        'HREFLANG_NO_SELF' => ['html', "<!-- sayfa kendini de listeler -->\n<link rel=\"alternate\" hreflang=\"tr\" href=\"https://SITE/PAGE-URL\">\n<link rel=\"alternate\" hreflang=\"en\" href=\"https://SITE/en/PAGE-URL\">"],
        'HREFLANG_NO_RETURN' => ['html', "<!-- HER dil sürümüne aynı küme eklenir -->\n<link rel=\"alternate\" hreflang=\"tr\" href=\"https://SITE/PAGE-URL\">\n<link rel=\"alternate\" hreflang=\"en\" href=\"https://SITE/en/PAGE-URL\">"],
        'SCHEMA_JSONLD_SYNTAX_ERROR' => ['html', "<script type=\"application/ld+json\">\n{\n  \"@context\": \"https://schema.org\",\n  \"@type\": \"Organization\",\n  \"name\": \"MARKA\"\n}\n</script>"],
        'SCHEMA_REQUIRED_FIELD_MISSING' => ['html', "<script type=\"application/ld+json\">\n{\n  \"@context\": \"https://schema.org\",\n  \"@type\": \"Product\",\n  \"name\": \"Ürün Adı\",\n  \"offers\": { \"@type\": \"Offer\", \"price\": \"199.90\", \"priceCurrency\": \"TRY\", \"availability\": \"https://schema.org/InStock\" }\n}\n</script>"],
        'SCHEMA_RECOMMENDED_FIELD_MISSING' => ['html', "<script type=\"application/ld+json\">\n{\n  \"@context\": \"https://schema.org\",\n  \"@type\": \"Organization\",\n  \"name\": \"MARKA\",\n  \"url\": \"https://SITE\",\n  \"logo\": \"https://SITE/logo.png\",\n  \"sameAs\": [\"https://www.linkedin.com/company/MARKA\"]\n}\n</script>"],
        'REDIRECT_CHAIN' => ['apache', "# .htaccess: eski adresi tek adımda nihai adrese yönlendirin\nRedirect 301 /eski-sayfa https://SITE/nihai-sayfa"],
        'SECURITY_NON_HTTPS' => ['apache', "# .htaccess: tüm HTTP isteklerini HTTPS'e yönlendirin\nRewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]"],
        'STATUS_4XX_CLIENT_ERROR' => ['apache', "# .htaccess: kaldırılan sayfayı en yakın sayfaya kalıcı yönlendirin\nRedirect 301 /silinen-sayfa https://SITE/yeni-sayfa"],
        'SITEMAP_URL_NOT_INDEXABLE' => ['xml', "<!-- sitemap.xml yalnızca 200 dönen, indekslenebilir nihai URL'leri içerir -->\n<url><loc>https://SITE/nihai-sayfa</loc></url>"],
        'SLOW_RESPONSE' => ['nginx', "# Nginx: statik dosyaları uzun süre önbelleğe alın, sıkıştırmayı açın\ngzip on;\nlocation ~* \\.(css|js|jpg|jpeg|png|webp|svg|woff2)$ { expires 30d; add_header Cache-Control \"public\"; }"],
    ];

    /**
     * @param  string[]  $ruleCodes
     * @return array<string, array{lang: string, code: string}>
     */
    public static function forRules(array $ruleCodes): array
    {
        $guides = [];
        foreach (array_unique($ruleCodes) as $code) {
            if (isset(self::GUIDES[$code])) {
                [$lang, $snippet] = self::GUIDES[$code];
                $guides[$code] = ['lang' => $lang, 'code' => $snippet];
            }
        }

        return $guides;
    }
}
