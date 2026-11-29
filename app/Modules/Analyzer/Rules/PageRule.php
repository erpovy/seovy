<?php

namespace App\Modules\Analyzer\Rules;

interface PageRule
{
    /**
     * @return array<int, array{rule_code: string, category: string, severity: string, title: string, description: string, evidence: array, recommendation: string}>
     */
    public function check(PageContext $page): array;
}
