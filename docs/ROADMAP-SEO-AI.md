# Seovy — SEO & Yapay Zeka Bulunurluk (GEO) Yol Haritası

> Hazırlayan: Claude (proje yönetimi / analiz) · Uygulayıcı: Antigravity Neon (teknik + tasarım)
> Tarih: 2026-11-29 · Baz commit: `9b98407`
>
> Antigravity için kurallar:
> - Görevleri **faz sırasıyla** yap. Her görev bitince kutuyu işaretle ve commit at (`feat:` / `fix:` …).
> - Her yeni kural için `tests/Unit/SeoRulesTest.php` veya ilgili test dosyasına test ekle. `php artisan test` ve `npm run build` geçmeden görev bitmiş sayılmaz.
> - Uydurma veri yok: ölçülemeyen değer "veri yok / yapılandırılmadı" olarak gösterilir.
> - Tüm dış HTTP istekleri `App\Modules\Crawler\SafeHttpClient` üzerinden yapılır (SSRF koruması).

---

## 0. Mevcut durum teşhisi (neden tatmin etmiyor)

| # | Sorun | Kanıt | Etki |
|---|---|---|---|
| 1 | **AI analizi SSRF korumasını atlıyor** | `AiSeoController.php:37,66,73,131` doğrudan `Http::` kullanıyor; `SafeHttpClient` import edilmiş ama kullanılmıyor | Güvenlik açığı (proje domaini iç IP'ye çözülürse) |
| 2 | AI analizi her sayfa açılışında canlı 4 HTTP isteği atıyor, sonuç saklanmıyor | `AiSeoController::show` | Yavaş, geçmiş/trend yok, rapora girmiyor |
| 3 | robots.txt ayrıştırması regex ile ve hatalı | `AiSeoController.php:41-51` — çoklu `User-agent` grupları, `Allow`, kısmi `Disallow: /path`, boş satır/yorum durumlarını yanlış okuyor | Bot izinleri yanlış raporlanıyor. Projede zaten `RobotsParser` var, kullanılmıyor |
| 4 | AI puanı keyfi: **40 taban puan**, bot başına +4 | `AiSeoController.php:164-187` | Hiçbir şey yapılmamış site bile ~60 alıyor; puan açıklanamıyor |
| 5 | Eksik AI botları | OAI-SearchBot, Claude-SearchBot, Claude-User, Perplexity-User, Meta-ExternalAgent, Amazonbot, CCBot, Googlebot/Bingbot (AI Overviews / Copilot bunlara bağlı) yok | Asıl "AI aramada görünürlük" botları ölçülmüyor |
| 6 | llms.txt yalnızca "var/yok" | içerik doğrulaması, link kontrolü yok; örnek llms.txt şablon metin (`/iletisim` sahte link) | Kullanıcıya gerçek değer üretmiyor |
| 7 | Schema analizi sadece tip adı | `SeoRuleEngine.php` §10 — zorunlu alan, `sameAs`, `author`, `datePublished` kontrolü yok; canlı fallback `stripos` ile string arıyor | Yanlış pozitif, derinlik yok |
| 8 | Kural seti sığ, `todo.md` abartılı | H2–H6 hiyerarşisi, hreflang, nofollow, mixed content, Open Graph/Twitter, viewport, görsel boyut, favicon, yanıt süresi kuralları **yok** ama todo.md'de `[x]` | Rapor "eksik" hissettiriyor |
| 9 | `crawled_pages` tablosu az alan saklıyor | H2-H6, OG, hreflang, görsel listesi, iç link anchor'ları, metin özeti saklanmıyor | Sonradan analiz/AI özeti imkânsız |
| 10 | Bulgular sayfa bazlı düz liste | `CrawlController.php:84-110` 20'li sayfalama | 300 adet "alt eksik" satırı → kullanıcı boğuluyor, öncelik görünmüyor |
| 11 | Sağlık puanı log-normalize, kategori kırılımı yok | `SeoRuleEngine::calculateHealthScore` | "Neden 72?" sorusuna cevap yok |
| 12 | AI içerik önerisi var gibi ama yok | `.env.example` `AI_PROVIDER`/`AI_API_KEY` var, `app/` içinde hiç kullanılmıyor | Vaat edilen özellik çalışmıyor |
| 13 | İç link önerisi sahte | `OnPageController.php:37-50` ilk 5 sayfayı alıp "Yüksek otoriteye sahip" diyor | Yanıltıcı (todo §2 kuralını ihlal) |
| 14 | Anahtar kelime analizi ham HTML'de sayıyor | `OnPageController.php:92` `substr_count($bodyLower…)` script/attribute içini de sayıyor | Yoğunluk yanlış |
| 15 | PageSpeed / CWV sonuçları tarama raporuna bağlı değil | `PageSpeedService` ayrı | Performans kategorisi raporda boş |

---

## Faz 1 — Güvenlik ve doğruluk düzeltmeleri (önce bu)

- [x] **1.1** `AiSeoController` içindeki tüm `Http::` çağrılarını `SafeHttpClient` ile değiştir. `PageSpeedService` ve `ProjectController.php:224` sabit Google host'una gittiği için kalabilir; ama kullanıcı URL'si içeriyorsa SafeHttpClient'a geçir.
  - Kabul: `tests/Unit/SsrfProtectionTest.php`'ye AI denetiminin private IP domaininde istek atmadığını gösteren test.
- [x] **1.2** AI bot izinlerini mevcut `App\Modules\Crawler\RobotsParser` ile hesapla (gerekirse parser'a `isAllowed(agent, path)` ekle). Regex'i sil.
  - Kabul: çoklu grup, `Allow` önceliği, `Disallow: /private`, wildcard `*` ve `$` için unit testler. Durumlar: `allowed`, `partially_blocked`, `blocked`, `blocked_by_wildcard`, `no_robots`.
- [x] **1.3** `OnPageController` sahte iç link önerisini kaldır; yerine Faz 3.4'teki gerçek algoritma gelene kadar bölümü "veri yetersiz" durumuyla gizle.
- [x] **1.4** Anahtar kelime sayımını temiz metin üzerinden yap (`SeoRuleEngine` zaten `cleanText` üretiyor → `page_data`'ya ekle, oradan kullan). Türkçe `mb_strtolower` + kelime sınırı (`\b` yerine unicode regex) kullan.
- [x] **1.5** `todo.md`'de gerçekte olmayan maddeleri `[ ]` veya `[~] kısmi` yap (H2-H6, hreflang, nofollow, mixed content, görsel boyut, AI içerik önerisi).

## Faz 2 — Veri modeli genişletme

- [x] **2.1** Yeni migration: `crawled_pages`'e ekle:
  `headings` (json: `{h2:[…],h3:[…]…}`), `og_tags` (json), `twitter_tags` (json), `hreflang` (json), `meta_viewport` (string), `images` (json, ilk 50: src, alt, width, height), `text_excerpt` (text, ilk ~2000 karakter temiz metin), `internal_anchors` (json, ilk 100: url, anchor, rel), `jsonld` (json, ham parse edilmiş bloklar, boyut sınırlı).
  _Yapıldı: `app/Modules/Analyzer/PageExtractor.php` çıkarıyor, `SeoRuleEngine` `page_data`'ya ekliyor. `ai_signals` sütunu Faz 4.3'e ertelendi (sinyaller orada tanımlanacak)._
- [x] **2.2** Yeni tablo `ai_visibility_audits`: `project_id, workspace_id, crawl_id nullable, score, breakdown(json), bots(json), llms_txt(json), schema(json), content(json), created_at`.
  _Yapıldı: migration + `App\Models\AiVisibilityAudit` (`BelongsToWorkspace` kapsamı) + `Project::aiVisibilityAudits()`. Policy ve izolasyon testi, tabloyu okuyan route'la birlikte Faz 4.1'de eklenecek._
- [x] **2.3** `seo_findings`'e `impact` (1-5) ve `effort` (1-5) sütunları; kural tanımında sabit değerlerle doldurulur (öncelik matrisi için).
  _Yapıldı: katalog `app/Modules/Analyzer/RulePriority.php`; `SeoFinding` `creating` olayı her kayıt yolunda doldurur. Yeni kural eklerken kataloğa da ekleyin (yoksa severity'den varsayılan gelir)._

## Faz 3 — SEO analiz motorunu derinleştirme

`SeoRuleEngine` 473 satır; yeni kurallar eklemeden önce **kural başına sınıf** yapısına böl: `app/Modules/Analyzer/Rules/*Rule.php` (`RuleInterface::check(PageContext): Finding[]`). `SeoRuleEngine` sadece orkestra eder. Mevcut testler kırılmamalı.

- [x] **3.1** Yeni sayfa kuralları (her biri kural kodu + kategori + severity + kanıt + öneri):
  - `HEADING_HIERARCHY_SKIP` (H2 olmadan H3 vb.), `HEADINGS_MISSING_H2` (uzun içerikte)
  - `HREFLANG_INVALID_CODE`, `HREFLANG_NO_SELF`, `HREFLANG_NO_RETURN` (site çapı, SiteAuditor)
  - `MIXED_CONTENT` (https sayfada http src/href)
  - `OG_MISSING` / `OG_IMAGE_MISSING`, `TWITTER_CARD_MISSING`
  - `VIEWPORT_MISSING`
  - `IMAGES_MISSING_DIMENSIONS` (CLS riski)
  - `SLOW_RESPONSE` (TTFB > 800ms warning, > 2000ms critical — eşik config'den)
  - `LINK_NOFOLLOW_INTERNAL` (iç linkte nofollow)
  - `URL_TOO_LONG`, `URL_UPPERCASE_OR_UNDERSCORE`
  - `TITLE_EQUALS_H1` (notice), `TITLE_MISSING_BRAND` (proje adı yoksa, notice)
  - `JS_RENDER_DEPENDENT` (body metni < 50 kelime ama çok sayıda script → "JS ile render ediliyor olabilir" uyarısı)
- [x] **3.2** Schema doğrulama: `Organization`, `LocalBusiness`, `Article`, `Product`, `FAQPage`, `BreadcrumbList`, `WebSite` için temel zorunlu/önerilen alan kontrolü (`SCHEMA_REQUIRED_FIELD_MISSING`). Rich result garantisi verme (todo §7).
- [x] **3.3** Sağlık puanını **kategori bazlı** yap: crawlability, indexability, meta, content, links, performance, security, ai — her biri 0-100, ağırlıklı ortalama genel puan. Formül `docs/architecture.md`'ye yazılsın ve UI'da "Puan nasıl hesaplandı?" açılır panelinde gösterilsin.
- [x] **3.4** Gerçek iç link önerisi: hedef sayfanın title/H1 terimlerini diğer sayfaların `text_excerpt`'inde ara; eşleşen ve hedefe henüz link vermeyen sayfaları öner. Öneride "hangi kelime eşleşti" kanıtı gösterilsin.
- [x] **3.5** Bulguları **kural bazında grupla**: `CrawlController::show` yeni prop `issueGroups` → `rule_code, title, severity, impact, effort, affected_pages_count, sample_urls[5]`. Liste varsayılanı gruplu; tıklayınca etkilenen URL'ler.


> **Faz 3 notu:** Yeni kurallar `app/Modules/Analyzer/Rules/*Rule.php` altında `PageRule::check(PageContext)` arayüzüyle yazıldı. `SeoRuleEngine` bu kuralları yalnızca 200 dönen sayfalarda çalıştırıyor. Faz 3 öncesinde motorun içine gömülü olan kurallar yerinde bırakıldı. Bunları sınıflara taşımak davranışı değiştirmediği için ertelendi ve bir kural değişeceği zaman taşınacak. Kategori puanında `ai` kategorisi Faz 4'te eklenecek. SLOW_RESPONSE eşikleri `config/seo.php` dosyasında tanımlı.

## Faz 4 — Yapay Zeka Bulunurluk (GEO) modülünü yeniden yaz

Hedef: "ChatGPT / Gemini / Perplexity / Claude / Google AI Overviews sitemi bulabilir, anlayabilir ve alıntılayabilir mi?" sorusuna **kanıtlı** cevap.

- [x] **4.1** Mantığı controller'dan `app/Modules/AiSeo/AiVisibilityAuditor.php` servisine taşı; `ProcessCrawlJob` bitince otomatik çalışsın + "Yeniden denetle" butonu kuyruğa iş atsın. Sonuç `ai_visibility_audits`'e yazılır; sayfa sadece DB'den okur.
- [x] **4.2** Bot listesi (config dosyası `config/ai_bots.php`, kolay güncellenebilir), 3 gruba ayrılmış:
  - **AI arama / alıntı** (görünürlük için kritik): OAI-SearchBot, ChatGPT-User, PerplexityBot, Perplexity-User, Claude-SearchBot, Claude-User, Googlebot (AI Overviews), Bingbot (Copilot), Applebot
  - **Model eğitimi** (tercih meselesi, puanı düşürmez): GPTBot, Google-Extended, ClaudeBot, Applebot-Extended, CCBot, Meta-ExternalAgent, Bytespider, Amazonbot, cohere-ai
  - UI'da her grup için ne anlama geldiği açıklansın. Eğitimi engelleyip aramaya izin veren site **doğru yapılandırılmış** sayılır.
- [x] **4.3** Sayfa bazlı AI sinyalleri (crawl sırasında `ai_signals` json'a):
  - Soru-cevap yapısı (soru biçimli H2/H3 sayısı), liste/tablo varlığı
  - İlk paragrafın doğrudan cevap niteliği (ilk 60 kelimede başlık terimleri geçiyor mu)
  - Yazar / tarih sinyali (`author`, `datePublished`/`dateModified`, `<time>`)
  - Kaynak gösterme (dış otorite link sayısı)
  - İçerik tazeliği (`dateModified` / `Last-Modified` yaşı)
  - Metin/HTML oranı ve JS bağımlılığı (AI botlarının çoğu JS çalıştırmaz)
- [x] **4.4** Varlık (entity) netliği: Organization/Person schema'da `name`, `logo`, `url`, `sameAs` (Wikipedia, Wikidata, LinkedIn, sosyal) var mı; NAP tutarlılığı; About/İletişim sayfası tespit.
- [x] **4.5** llms.txt: var/yok + format doğrulama (H1, `>` özet, `##` bölümler, link listesi), linklerin 200 dönmesi, boyut. **Oluşturucu**: şablon metin yerine son crawl'dan gerçek sayfalar (en çok iç link alan 20 sayfa, title + meta description) ile üret.
- [x] **4.6** Yeni AI puanı — taban puan yok, 5 bileşen × 20 puan, her biri gerekçeli:
  1. Erişim (AI arama botları izinli mi, sayfa 200 + JS'siz okunabilir mi)
  2. Anlaşılabilirlik (schema kalitesi, varlık netliği, başlık yapısı)
  3. Alıntılanabilirlik (soru-cevap, doğrudan cevap, liste/tablo, istatistik)
  4. Güvenilirlik (yazar, tarih, kaynak, HTTPS, About/İletişim)
  5. Keşfedilebilirlik (sitemap, llms.txt, iç link derinliği, indekslenebilirlik)
  - Her bileşen için "puan kaybettiren 3 neden + nasıl düzeltilir" listesi döner.
- [x] **4.7** AI bulgularını `seo_findings`'e `category = 'ai'` olarak yaz → görev dönüştürme, rapor, tarama karşılaştırması otomatik çalışır.
- [ ] **4.8** (Opsiyonel, AI anahtarı varsa) **AI görünürlük testi**: kullanıcı 5-10 hedef soru girer ("İstanbul'da en iyi X firması?"); yapılandırılmış sağlayıcıya (Perplexity/OpenAI web search API) sorulur, cevapta domain/marka geçiyor mu, alıntılanan rakip domainler neler — sonuç tarihli saklanır, trend grafiği. Anahtar yoksa bölüm "yapılandırılmadı" durumunda; maliyet sınırı ve kullanıcı onayı zorunlu (todo §8).


> **Faz 4 notu:**
> - **Yapılanlar:** AI denetimi `app/Modules/AiSeo/` altında çalışıyor (AiVisibilityAuditor, AiScore, LlmsTxt, EntityAnalyzer). Sayfa sinyalleri `crawled_pages.ai_signals` sütununa yazılıyor ve `Analyzer/AiSignals` içinde hesaplanıyor.
> - **Yetki:** AI sayfası proje `view` yetkisiyle okunuyor. "Yeniden denetle" proje `crawl` yetkisi istiyor ve dakikada 5 istekle sınırlı.
> - **4.8 ertelendi:** AI görünürlük testi sağlayıcı anahtarı, maliyet limiti ve kullanıcı onayı gerektiriyor. Faz 5'teki sağlayıcı arayüzü (`AiProvider`) üzerine kurulacak.

## Faz 5 — AI içerik önerileri (gerçek entegrasyon)

- [x] **5.1** `app/Modules/AiAssist/` — `AiProviderInterface` + `ClaudeProvider` (varsayılan model `claude-sonnet-5-5`), `OpenAiProvider`, `GeminiProvider`. `.env` `AI_PROVIDER` / `AI_API_KEY` ile seçilir; anahtarlar `Integration` modelinde şifreli de saklanabilir.
- [x] **5.2** Özellikler (hepsi önizleme + kullanıcı onayı, otomatik yayın yok):
  - Bulgu için düzeltme önerisi (ör. eksik meta description → 3 aday)
  - Sayfa için FAQ + FAQPage JSON-LD taslağı
  - llms.txt sayfa açıklamalarını iyileştirme
  - Organization schema taslağı
- [x] **5.3** Workspace bazlı aylık token/maliyet limiti ve kullanım kaydı (plan limitleriyle aynı atomik mantık).


> **Faz 5 notu:**
> - **Sağlayıcı:** `app/Modules/AiAssist/` altında `AiProvider` arayüzü ve `ClaudeProvider` var (resmi `anthropic-ai/sdk`). Varsayılan model `claude-opus-5-5`; `AI_MODEL` ile değiştirilebilir. Daha düşük maliyet için `claude-sonnet-5-5` seçilebilir. Çıktı JSON şemasıyla alınıyor. Model bir isteği reddederse sunucu tarafında yedek modele geçiliyor (`fallbacks: default`).
> - **Ertelenenler:** OpenAI ve Gemini sağlayıcıları ile anahtarın `Integration` modelinde şifreli saklanması, ihtiyaç doğana kadar ertelendi. Arayüz bu sağlayıcıların sonradan eklenmesine hazır.
> - **Kota:** Her istek, en kötü durum token miktarını workspace satır kilidi altında önceden rezerve ediyor. Çağrıdan sonra gerçek kullanım `ai_usage_logs` tablosuna yazılıyor. Böylece eşzamanlı istekler kotayı aşamıyor.
> - **Onay ve çıktı:** Kullanıcı her istekten önce kalan kotayı görüp onaylıyor. Sonuçlar yalnızca önizleme olarak gösteriliyor. JSON-LD modelden alınmıyor, sunucuda kuruluyor.

## Faz 6 — Raporlama ve tasarım (Antigravity tasarım sorumluluğu)

Tasarım ilkesi: **"Önce ne yapmalıyım?"** sorusuna 5 saniyede cevap. Mevcut tema/token sistemi (`useTheme`, Tailwind) korunur, açık/koyu tema ve mobil zorunlu.

- [x] **6.1** **Proje Genel Bakış** yeni ekranı: üstte Genel SEO puanı + AI Bulunurluk puanı (iki büyük gösterge, önceki taramaya göre ±), altında 8 kategori kartı (puan + kritik sayısı + sparkline trend).
- [x] **6.2** **Öncelik matrisi**: impact × effort ızgarası; "Hızlı kazanımlar" (yüksek etki, düşük efor) üstte. Her satırda "Göreve dönüştür".
- [x] **6.3** Crawl detay ekranı (`Crawls/Show.vue`, 831 satır → bileşenlere böl): gruplu sorun listesi, sağ panelde açıklama + kanıt + "nasıl düzeltilir" (kod örneği ile) + etkilenen URL'ler.
- [x] **6.4** AI Bulunurluk ekranı (`AiSeo/Show.vue` yeniden): 5 bileşen radar/çubuk grafiği, bot erişim tablosu (arama vs eğitim grupları ayrı), varlık kartı, llms.txt doğrulama + üretici, sayfa bazlı "en alıntılanabilir / en zayıf 10 sayfa", geçmiş puan trendi.
- [x] **6.5** Tek sayfa analizi (`OnPage/Show.vue`): SERP önizleme + sosyal paylaşım (OG) önizleme + başlık ağacı + AI sinyalleri + gerçek iç link önerileri.
- [x] **6.6** PDF/CSV rapora: yönetici özeti (ilk sayfa: 2 puan, top 5 aksiyon), kategori kırılımı, AI bölümü, tarama karşılaştırması (yeni/çözülen/devam eden).
- [x] **6.7** Her ekranda boş / yükleniyor / hata / "yapılandırılmadı" durumları; tüm metinler i18n (`resources/js/i18n`) TR + EN.


> **Faz 6 notu:**
> - **Proje genel bakışı:** İki puan ve önceki taramaya göre değişimi, kategori kartları (sparkline trendiyle) ve öncelik matrisi bulunuyor. Bileşenler: `ProjectOverviewPanel`, `Sparkline`. Matristen "Göreve dönüştür" grubun ilk bulgusunu göreve çeviriyor.
> - **Ortak gruplama:** Bulgu gruplama `Analyzer/IssueGroups` sınıfında toplandı. Tarama ekranı, genel bakış ve PDF bu sınıfı ortak kullanıyor.
> - **PDF:** İlk sayfa yönetici özeti (2 puan, ilk 5 aksiyon ve çözümleri). Sonraki sayfalar: kategori kırılımı, AI bileşenleri, tarama karşılaştırması ve tüm sorun grupları.
> - **CSV:** Sayfa başına AI alıntılanabilirlik sütunu eklendi.
> - **AI ekranı:** En çok ve en az alıntılanabilir 10 sayfa ile puan geçmişi eklendi.
> - **On-Page ekranı:** OG önizleme, başlık ağacı ve AI sinyalleri eklendi (`PageInsights`).
> - **6.3:** `Crawls/Show` 890 satırdan 435 satıra indi. Ayrılan bileşenler: `IssueGroupsList`, `ScoreBreakdown`, `FindingsTable`, `PagesTable`, `Paginator`, `FindingDetailPanel` ve ortak `format.ts`. Detay artık sağdan açılan bir panel; panelde açıklama, kanıt, öneri, kural başına kopyalanabilir kod örneği (`Analyzer/FixGuide`) ve kuralın etkilediği tüm URL'ler (en fazla 200, `crawls.rule-pages`) var.
> - **Güvenlik:** Tarama ve rapor route'ları artık taramanın URL'deki projeye ait olduğunu doğruluyor (404).
> - **Henüz yapılmadı:** Yeni metinler yalnızca TR ve EN dillerinde var. AI bileşenleri için radar grafiği yerine mevcut çubuk görünüm korundu.

## Faz 7 — Doğrulama

- [x] **7.1** `tests/Fixtures/` altına bilinen sorunlu HTML örnekleri (her yeni kural için 1 pozitif, 1 negatif).
- [x] **7.2** `AiVisibilityAuditor` için unit test: robots varyasyonları, llms.txt geçerli/geçersiz, schema eksik alan, puan bileşenleri.
- [x] **7.3** Feature test: crawl tamamlanınca AI denetimi kuyruğa düşüyor, sonuç başka workspace'ten okunamıyor.
- [ ] **7.4** Gerçek 3 site üzerinde (küçük kurumsal, blog, e-ticaret) manuel karşılaştırma: Seovy bulguları vs Screaming Frog / Lighthouse; farklar `docs/validation.md`'ye.
- [x] **7.5** `php artisan test`, `npm run build`, `vendor/bin/pint --test` yeşil.


> **Faz 7 notu:**
> - **7.1:** Her yeni sayfa kuralı için `tests/Fixtures/rules/RULE.positive|negative.html` dosyaları eklendi ve `RuleFixturesTest` ile çalıştırılıyor.
> - **7.2:** `AiVisibilityAuditorTest` şunları test ediyor: robots varyasyonları (yalnızca eğitim botunun engellenmesi, wildcard, 5xx, 404), llms.txt formatı ve kırık link kontrolü, eksik varlık şeması, bileşen puanlarının toplamı.
> - **7.3:** AI denetimi, kuyruktaki tarama işinin (`ProcessCrawlJob`) sonunda çalışıyor; `SiteWideCrawlTest` bunu doğruluyor. "Yeniden denetle" `RunAiVisibilityAuditJob` işini kuyruğa atıyor. Başka çalışma alanından gelen istek 404 alıyor; denetim kaydı da workspace filtresiyle gizleniyor.
> - **7.4 açık:** Gerçek sitelerde Screaming Frog ve Lighthouse karşılaştırmasını insan yapmalı. Prosedür ve tablo `docs/validation.md` dosyasında.
> - **7.5:** Pint repo genelinde ayrı bir style commit'iyle uygulandı.

---

## Öncelik özeti

| Sıra | Faz | Neden |
|---|---|---|
| 1 | Faz 1 | Güvenlik açığı + yanlış sonuçlar; güveni bozuyor |
| 2 | Faz 2 + 3.5 + 6.3 | Veriyi sakla, bulguları grupla → en hızlı algılanan iyileşme |
| 3 | Faz 4 | Ürünün farkı: AI bulunurluk |
| 4 | Faz 3 (kalan) + 6 | Derinlik + tasarım |
| 5 | Faz 5 | Opsiyonel AI anahtarına bağlı |
| 6 | Faz 7 | Her fazda sürekli; sonunda gerçek site karşılaştırması |
