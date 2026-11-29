# Seovy Bulgu Doğrulaması (Roadmap 7.4)

Amaç: Seovy'nin bulgularını Screaming Frog ve Lighthouse ile gerçek sitelerde karşılaştırmak. Kaçırılan (false negative) ve yanlış alarm veren (false positive) kuralları bulup düzeltmek.

> **Durum:** Henüz yapılmadı. Bu adım gerçek sitelerde ve lisanslı araçlarla insan tarafından yapılmalı. Otomatik testler (`tests/Fixtures/rules`, `RuleFixturesTest`, `AiVisibilityAuditorTest`) kuralların bilinen örneklerde doğru çalıştığını gösterir. Gerçek sitelerdeki doğruluğu kanıtlamaz.

## Seçilecek siteler

İzinli ya da kendi sitelerimiz olmalı. Taramayı hız sınırına uyarak yapın.

| Tür | Site | Neden |
|---|---|---|
| Küçük kurumsal | (doldurun) | Az sayfa; meta, schema ve iletişim sinyalleri |
| Blog | (doldurun) | Yazar, tarih, başlık yapısı, AI alıntılanabilirlik |
| E-ticaret | (doldurun) | Product schema, yönlendirme, kopya içerik, derin sayfalar |

## Adımlar

1. Her site için Seovy'de proje oluşturun ve tam tarama yapın: `max_pages` sitenin tamamını kapsasın, derinlik 5.
2. Aynı siteyi Screaming Frog ile varsayılan ayarlarla, robots.txt'ye uyarak tarayın.
3. Lighthouse'u ana sayfada ve rastgele seçilen 3 iç sayfada mobil modda çalıştırın.
4. Aşağıdaki tabloyu kural bazında doldurun. Sayı = etkilenen sayfa sayısı.
5. Farkı %10'dan büyük olan her satır için 3 örnek URL'yi elle inceleyin. Hatanın kimde olduğunu yazın: Seovy mi, diğer araç mı?
6. Seovy'nin hatalı çıktığı her kural için `tests/Fixtures/rules` altına o örneği ekleyin, testi kırmızıya düşürün, sonra kuralı düzeltin.

## Karşılaştırma tablosu (site başına bir tane)

| Kontrol | Seovy kuralı | Seovy | Screaming Frog | Lighthouse | Fark nedeni / karar |
|---|---|---|---|---|---|
| Eksik title | `TITLE_MISSING` | | Page Titles > Missing | Document has a `<title>` | |
| Kopya title | `DUPLICATE_TITLE` | | Page Titles > Duplicate | – | |
| Eksik meta description | `META_DESCRIPTION_MISSING` | | Meta Description > Missing | Document has a meta description | |
| Eksik H1 | `H1_MISSING` | | H1 > Missing | – | |
| 4xx sayfalar | `STATUS_4XX_CLIENT_ERROR` | | Response Codes > Client Error | – | |
| Kırık iç link | `BROKEN_INTERNAL_LINK` | | Inlinks to 4xx | – | |
| Yönlendirme zinciri | `REDIRECT_CHAIN` | | Redirect Chains rapor | – | |
| Canonical eksik/geçersiz | `CANONICAL_MISSING`, `CANONICAL_TARGET_INVALID` | | Canonicals | – | |
| noindex | `ROBOTS_NOINDEX` | | Directives > Noindex | Page isn't blocked from indexing | |
| Yetim sayfa | `ORPHAN_PAGE` | | Sitemaps > Orphan URLs | – | |
| Alt metni eksik görsel | `IMAGES_MISSING_ALT` | | Images > Missing Alt Text | Image elements have `[alt]` | |
| Boyutsuz görsel | `IMAGES_MISSING_DIMENSIONS` | | Images > Missing Size Attributes | Image elements have explicit width and height | |
| Viewport | `VIEWPORT_MISSING` | | – | Has a `<meta name="viewport">` | |
| Karışık içerik | `MIXED_CONTENT` | | Security > Mixed Content | Uses HTTPS | |
| hreflang | `HREFLANG_*` | | Hreflang | `hreflang` geçerli | |
| Yapısal veri | `SCHEMA_*` | | Structured Data | Structured data is valid | |
| Yavaş yanıt | `SLOW_RESPONSE` | | Response Times | Server response time (TTFB) | |

## Bilinen ve beklenen farklar

- **Sayfa sınırı:** Seovy `max_pages` sınırında durur. Yetim sayfa ve kırık link sayıları yalnızca tarama tamamlandığında kıyaslanabilir.
- **Yanıt süresi:** Seovy sunucu yanıt süresini ölçer, Lighthouse TTFB ve sayfanın tamamını ölçer. Mutlak değerler farklı çıkar, eğilim aynı olmalıdır.
- **JavaScript:** Seovy JavaScript çalıştırmaz. Screaming Frog'un JS render modu açıksa SPA sitelerde içerik farkı beklenir. Bu fark `JS_RENDER_DEPENDENT` kuralının amacına uygundur.
- **AI görünürlük puanı:** Bu puanın Screaming Frog veya Lighthouse'ta karşılığı yok. AI bölümü elle doğrulanır: robots.txt'yi okuyun, llms.txt'yi açın, schema'yı Google Zengin Sonuçlar Testi ile kontrol edin.
