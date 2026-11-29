<?php

namespace App\Modules\Analyzer\Rules;

final class TitleBrandRule implements PageRule
{
    public function check(PageContext $page): array
    {
        $title = trim((string) ($page->page['title'] ?? ''));
        if ($title === '') {
            return []; // TITLE_MISSING already covers it
        }
        $findings = [];
        $lowerTitle = mb_strtolower($title);

        $h1 = $page->page['h1_tags'] ?? [];
        if (count($h1) === 1 && mb_strtolower(trim($h1[0])) === $lowerTitle) {
            $findings[] = Finding::make('TITLE_EQUALS_H1', 'meta', 'notice',
                'Başlık (Title) ile H1 Aynı',
                'Title ve H1 birebir aynı. İkisini farklılaştırmak sayfaya daha fazla ilgili terim kazandırır.',
                ['title' => $title],
                'H1\'i sayfadaki okuyucuya, title\'ı arama sonucundaki tıklamaya göre ayrı ayrı yazın.');
        }

        // Brand = project name or the domain's main label (seovy.com -> seovy)
        $label = explode('.', (string) preg_replace('/^www\./', '', $page->projectDomain))[0];
        $brands = array_values(array_unique(array_filter([mb_strtolower(trim((string) $page->projectName)), mb_strtolower($label)])));
        if ($brands && ! array_filter($brands, fn (string $b) => str_contains($lowerTitle, $b))) {
            $findings[] = Finding::make('TITLE_MISSING_BRAND', 'meta', 'notice',
                'Başlıkta Marka Adı Yok',
                'Title marka adını içermiyor. Marka adı arama sonuçlarında tanınırlığı ve AI sistemlerinin markayı doğru eşleştirmesini güçlendirir.',
                ['title' => $title, 'brand' => $brands],
                'Başlığın sonuna " | Marka" biçiminde marka adını ekleyin.');
        }

        return $findings;
    }
}
