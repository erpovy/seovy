<?php

return [
    // Server response time thresholds for the SLOW_RESPONSE rule (milliseconds)
    'slow_response_warning_ms' => (int) env('SEO_SLOW_RESPONSE_WARNING_MS', 800),
    'slow_response_critical_ms' => (int) env('SEO_SLOW_RESPONSE_CRITICAL_MS', 2000),
];
