<?php

/*
 * AI crawler user agents, grouped by what allowing them means.
 * Keep this list current: vendors add and rename bots often.
 *
 * search:   fetch pages to answer or cite in AI search results. Blocking them removes the site from those answers.
 * training: collect content for model training. Allowing or blocking is a business choice and never lowers the score.
 */
return [
    'search' => [
        'OAI-SearchBot' => ['name' => 'ChatGPT Search', 'company' => 'OpenAI'],
        'ChatGPT-User' => ['name' => 'ChatGPT kullanıcı istekleri', 'company' => 'OpenAI'],
        'PerplexityBot' => ['name' => 'Perplexity Search', 'company' => 'Perplexity'],
        'Perplexity-User' => ['name' => 'Perplexity kullanıcı istekleri', 'company' => 'Perplexity'],
        'Claude-SearchBot' => ['name' => 'Claude Search', 'company' => 'Anthropic'],
        'Claude-User' => ['name' => 'Claude kullanıcı istekleri', 'company' => 'Anthropic'],
        'Googlebot' => ['name' => 'Google Search ve AI Overviews', 'company' => 'Google'],
        'Bingbot' => ['name' => 'Bing ve Microsoft Copilot', 'company' => 'Microsoft'],
        'Applebot' => ['name' => 'Siri ve Spotlight', 'company' => 'Apple'],
    ],
    'training' => [
        'GPTBot' => ['name' => 'OpenAI model eğitimi', 'company' => 'OpenAI'],
        'Google-Extended' => ['name' => 'Gemini model eğitimi', 'company' => 'Google'],
        'ClaudeBot' => ['name' => 'Anthropic model eğitimi', 'company' => 'Anthropic'],
        'Applebot-Extended' => ['name' => 'Apple Intelligence eğitimi', 'company' => 'Apple'],
        'CCBot' => ['name' => 'Common Crawl', 'company' => 'Common Crawl'],
        'Meta-ExternalAgent' => ['name' => 'Meta AI eğitimi', 'company' => 'Meta'],
        'Bytespider' => ['name' => 'ByteDance AI', 'company' => 'ByteDance'],
        'Amazonbot' => ['name' => 'Amazon AI', 'company' => 'Amazon'],
        'cohere-ai' => ['name' => 'Cohere', 'company' => 'Cohere'],
    ],
];
