# Seovy — Mimari ve Modül Tasarım Belgesi

Seovy; web sitelerini taramak, teknik SEO sorunlarını saptamak, sayfa içi SEO ve görevleri yönetmek, arama performansını izlemek ve raporlamak üzere tasarlanmış **Laravel 12 tabanlı modüler bir monolittir**.

---

## 1. Mimari Prensipler

1. **Modüler Monolit**: Mikroservislerin dağıtık işlem ve ağ gecikmesi karmaşıklığından kaçınırken, etki alanları (domain boundary) net ayrılmış servisler halinde organize edilir.
2. **Kuyruk Öncelikli Asenkron İşleme**: Tarama istekleri, robots/sitemap ayrıştırma, sayfa analizi, PDF üretimi ve e-posta gönderimleri arka plan kuyruklarında (`redis`) çalışır. HTTP istekleri hiçbir zaman uzun süren tarama işlemlerini bloklamaz.
3. **Katı Çok Kiracılı (Multi-Tenant) İzolasyon**: Veriler doğrudan `Workspace` (Çalışma Alanı) varlığına bağlanır. Tüm sorgular `BelongsToWorkspace` trait'i, global scope'lar ve Laravel Policy sınıfları üzerinden süzülür. Kullanıcılar yalnızca üye oldukları çalışma alanlarına erişebilir.
4. **Çift Kurulum Modu (Single-Tenant vs Multi-Tenant SaaS)**: Kod tabanı, `APP_INSTALL_MODE=self_hosted` olduğunda tek kullanıcılı/kurumsal modda sınırsız kaynakla çalışabilir; `APP_INSTALL_MODE=saas` olduğunda ise plan bazlı kota kontrolleri ve Stripe ödeme katmanını devreye alır.

---

## 2. Temel Modüller

```
app/
├── Modules/
│   ├── Auth/              # Kimlik doğrulama, iki faktörlü koruma, oturumlar
│   ├── Workspace/         # Çalışma alanları, roller (Owner, Admin, Specialist, Viewer), davetler
│   ├── Project/           # Web sitesi / proje yönetimi, tarama ayarları, sahiplik doğrulama
│   ├── Crawler/           # SSRF korumalı HTTP istemcisi, robots.txt, sitemap ayrıştırıcı, kuyruk yöneticisi
│   ├── Analyzer/          # 25+ teknik SEO analiz kuralı, sağlık skoru motoru, bulgular
│   ├── ContentWorkspace/  # Sayfa içi analiz, SERP önizleme, görevler (tasks)
│   ├── Integrations/      # Google Search Console, Google Analytics 4, PageSpeed Insights, SERP adaptörleri
│   ├── Reports/           # PDF denetim raporu üretimi, CSV dışa aktarımı, süreli güvenli linkler
│   ├── Billing/           # Planlar, kotalar, Stripe test entegrasyonu, webhook'lar
│   └── Admin/             # Platform yönetim paneli, denetim izi (audit log), sistem sağlığı
```

---

## 3. Rol ve Yetki Matrisi (Workspace RBAC)

| Eylem | Owner (Sahip) | Admin (Yönetici) | Specialist (Uzman) | Viewer (Salt Okunur) |
|---|:---:|:---:|:---:|:---:|
| Çalışma Alanını Silme/Aktarma | ✓ | ✗ | ✗ | ✗ |
| Ekip Üyesi Ekleme / Rol Değiştirme | ✓ | ✓ | ✗ | ✗ |
| Plan / Fatura Yönetimi (SaaS) | ✓ | ✓ | ✗ | ✗ |
| Proje Ekleme / Silme / Ayarlama | ✓ | ✓ | ✓ | ✗ |
| Tarama Başlatma / Durdurma / İptal | ✓ | ✓ | ✓ | ✗ |
| Görev Açma / Güncelleme | ✓ | ✓ | ✓ | ✗ |
| Bulguları ve Raporları İnceleme | ✓ | ✓ | ✓ | ✓ |
| Rapor PDF / CSV İndirme | ✓ | ✓ | ✓ | ✓ |

Platform Yöneticisi (`is_platform_admin = true`) rolü ise çalışma alanı rollerinden tamamen ayrı olup tüm sistemi denetleme ve platform genelinde yönetim yetkisine sahiptir.

## 4. Sağlık Puanı (Health Score) Formülü

Kaynak: `app/Modules/Analyzer/HealthScore.php`. Tarama sayfasındaki "Puan nasıl hesaplandı?" paneli aynı ağırlıkları gösterir.

1. Her bulgu bir kategoriye aittir. Kategoriler: crawlability, indexability, meta, content, links, performance, security.
2. Aynı sayfadaki aynı kural bir kez sayılır. Örneğin bir sayfadaki 10 boş çapa metni tek sorundur. Sayılan değer o kuralın en ağır severity puanıdır:
   - kritik = 10
   - uyarı = 4
   - bilgi = 1
3. Kategori puanı şöyle hesaplanır:
   - `ceza = toplam puan ÷ (taranan sayfa × 10)`
   - `kategori puanı = 100 × (1 − min(1, ceza))`

   Örnek: her sayfada bir kritik sorun olan kategori 0 alır. Her sayfada bir uyarı varsa 60, her sayfada bir bilgi varsa 90 alır.
4. Genel puan, kategori puanlarının ağırlıklı ortalamasıdır. Ağırlıklar:
   - crawlability 20
   - indexability 20
   - meta 15
   - content 15
   - links 10
   - performance 10
   - security 10
   - ai 10
5. `ai` kategorisinin puanı, o taramanın AI görünürlük denetimi puanıdır. AI bulguları site düzeyinde olduğu için sayfa formülü burada uygulanmaz. Taramanın AI denetimi yoksa `ai` kategorisi genel puana katılmaz.

Kategori puanları `crawls.summary.category_scores` alanında saklanır.

## 5. AI Görünürlük Puanı

Kaynak: `app/Modules/AiSeo/AiScore.php`. Bu kodu `AiVisibilityAuditor` çalıştırır. Denetim iki durumda çalışır: her taramanın sonunda otomatik olarak ve "Yeniden denetle" ile kuyrukta. Sonuç `ai_visibility_audits` tablosuna yazılır.

- **Puan yapısı:** Taban puan yok. Puan 5 bileşenden oluşur ve her bileşen 20 puandır: Erişim, Anlaşılabilirlik, Alıntılanabilirlik, Güvenilirlik, Keşfedilebilirlik.
- **Kontroller:** Her puan adı konmuş bir kontrolden gelir. Kaybedilen her puanın bir gerekçesi ve bir düzeltme önerisi vardır. Arayüzde her bileşen için en çok puan kaybettiren 3 neden gösterilir.
- **Hedef oranlar:** Oran kontrollerinin bir hedefi var. Örneğin soru başlığında hedef sayfaların %30'udur ve hedefe ulaşan tam puan alır.
- **Bulgulara dönüşen kontroller:** Puanının yarısından azını alan kontrol, `category = 'ai'` olan site düzeyinde bir bulguya dönüşür. Yeniden denetimde bu bulgular yerinde güncellenir. Çözülen bulgular silinir.
- **AI botları:** `config/ai_bots.php` dosyasında iki grup var:
  - **search:** Bu botları engellemek puan kaybettirir.
  - **training:** Bu grup puanı hiç etkilemez.
