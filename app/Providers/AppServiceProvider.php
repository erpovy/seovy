<?php

namespace App\Providers;

use Anthropic\Client;
use App\Modules\AiAssist\AiProvider;
use App\Modules\AiAssist\ClaudeProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // shortcut: only Claude is implemented; add a match on config('ai.provider') when a second provider is needed
        $this->app->bind(AiProvider::class, fn () => new ClaudeProvider(
            new Client(apiKey: (string) config('ai.api_key')),
            (string) config('ai.model'),
            (string) config('ai.effort'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
