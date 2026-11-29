<?php

namespace App\Modules\Analyzer\Rules;

final class Finding
{
    public static function make(string $code, string $category, string $severity, string $title, string $description, array $evidence, string $recommendation): array
    {
        return [
            'rule_code' => $code,
            'category' => $category,
            'severity' => $severity,
            'title' => $title,
            'description' => $description,
            'evidence' => $evidence,
            'recommendation' => $recommendation,
        ];
    }
}
