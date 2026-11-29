<?php

namespace App\Modules\Analyzer\Rules;

final class SocialMetaRule implements PageRule
{
    public function check(PageContext $page): array
    {
        $og = $page->page['og_tags'] ?? [];
        $twitter = $page->page['twitter_tags'] ?? [];
        $findings = [];

        if (! $og) {
            $findings[] = Finding::make('OG_MISSING', 'meta', 'notice',
                'Open Graph Etiketleri Eksik',
                'Sayfada og:title, og:description gibi Open Graph etiketleri yok. Paylaşımlarda ve sohbet uygulaması önizlemelerinde başlık ve görsel rastgele seçilir.',
                ['og_tags' => []],
                'og:title, og:description, og:image ve og:url etiketlerini ekleyin.');
        } elseif (empty($og['og:image'])) {
            $findings[] = Finding::make('OG_IMAGE_MISSING', 'meta', 'notice',
                'Open Graph Görseli (og:image) Eksik',
                'Open Graph etiketleri var ama og:image yok. Paylaşım önizlemeleri görselsiz görünür ve tıklanma oranı düşer.',
                ['og_tags' => array_keys($og)],
                'En az 1200×630 piksel, mutlak URL\'li bir og:image ekleyin.');
        }

        if (empty($twitter['twitter:card'])) {
            $findings[] = Finding::make('TWITTER_CARD_MISSING', 'meta', 'notice',
                'Twitter/X Kart Etiketi Eksik',
                'twitter:card etiketi yok. X paylaşımlarında büyük görselli kart yerine küçük önizleme çıkar.',
                ['twitter_tags' => array_keys($twitter)],
                '<meta name="twitter:card" content="summary_large_image"> ekleyin.');
        }

        return $findings;
    }
}
