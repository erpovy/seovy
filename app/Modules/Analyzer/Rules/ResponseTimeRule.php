<?php

namespace App\Modules\Analyzer\Rules;

final class ResponseTimeRule implements PageRule
{
    public function check(PageContext $page): array
    {
        $ms = (int) ($page->page['response_time_ms'] ?? 0);
        $warning = (int) ($page->settings['slow_response_warning_ms'] ?? 800);
        $critical = (int) ($page->settings['slow_response_critical_ms'] ?? 2000);
        if ($ms <= $warning) {
            return [];
        }

        return [Finding::make('SLOW_RESPONSE', 'performance', $ms > $critical ? 'critical' : 'warning',
            "Yavaş Sunucu Yanıtı ({$ms} ms)",
            "Sunucu bu sayfaya {$ms} ms'de yanıt verdi (eşik: {$warning} ms). Yavaş yanıt hem kullanıcıyı hem de tarama bütçesini olumsuz etkiler.",
            ['response_time_ms' => $ms, 'warning_ms' => $warning, 'critical_ms' => $critical],
            'Sayfa önbelleği (full-page cache), veritabanı sorgu optimizasyonu ve CDN ile sunucu yanıt süresini düşürün.')];
    }
}
