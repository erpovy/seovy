<?php

namespace App\Modules\Analyzer\Rules;

final class MobileRule implements PageRule
{
    public function check(PageContext $page): array
    {
        $findings = [];

        if (empty($page->page['meta_viewport'])) {
            $findings[] = Finding::make('VIEWPORT_MISSING', 'meta', 'warning',
                'Viewport Meta Etiketi Eksik',
                'Sayfada <meta name="viewport"> yok. Mobilde sayfa masaüstü genişliğinde küçültülmüş görünür; Google mobil öncelikli dizinleme yapar.',
                ['meta_viewport' => null],
                '<meta name="viewport" content="width=device-width, initial-scale=1"> ekleyin.');
        }

        $unsized = array_values(array_filter($page->page['images'] ?? [], fn (array $img) => empty($img['width']) || empty($img['height'])));
        if ($unsized) {
            $count = count($unsized);
            $findings[] = Finding::make('IMAGES_MISSING_DIMENSIONS', 'performance', 'notice',
                "Boyutu Belirtilmemiş {$count} Görsel",
                'Bazı görsellerde width/height nitelikleri yok. Tarayıcı yer ayıramadığı için görsel yüklenince sayfa kayar (CLS, Core Web Vitals).',
                ['count' => $count, 'images' => array_slice(array_column($unsized, 'src'), 0, 10)],
                'Görsellere gerçek oranlarını veren width ve height nitelikleri ekleyin (CSS aspect-ratio da kullanılabilir).');
        }

        return $findings;
    }
}
