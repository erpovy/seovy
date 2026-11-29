<?php

namespace App\Modules\Analyzer\Rules;

final class InternalNofollowRule implements PageRule
{
    public function check(PageContext $page): array
    {
        $nofollow = array_values(array_unique(array_column(array_filter(
            $page->page['internal_anchors'] ?? [],
            fn (array $a) => str_contains((string) $a['rel'], 'nofollow')
        ), 'url')));
        if (! $nofollow) {
            return [];
        }
        $count = count($nofollow);

        return [Finding::make('LINK_NOFOLLOW_INTERNAL', 'links', 'notice',
            "İç Bağlantıda nofollow ({$count})",
            'Sayfa kendi sitenizdeki sayfalara rel="nofollow" ile bağlantı veriyor. Bu, iç sayfalara giden sıralama sinyalini boşa harcar.',
            ['count' => $count, 'urls' => array_slice($nofollow, 0, 10)],
            'İç bağlantılardan nofollow\'u kaldırın; taranmasını istemediğiniz sayfaları robots.txt veya noindex ile yönetin.')];
    }
}
