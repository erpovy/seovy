<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crawled_pages', function (Blueprint $table) {
            $table->json('headings')->nullable();          // {h2: [...], ..., h6: [...]}
            $table->json('og_tags')->nullable();           // {"og:title": "...", ...}
            $table->json('twitter_tags')->nullable();      // {"twitter:card": "...", ...}
            $table->json('hreflang')->nullable();          // [{lang, href}]
            $table->string('meta_viewport')->nullable();
            $table->json('images')->nullable();            // [{src, alt, width, height}], capped
            $table->text('text_excerpt')->nullable();      // visible main text, capped
            $table->json('internal_anchors')->nullable();  // [{url, anchor, rel}], capped
            $table->json('jsonld')->nullable();            // decoded JSON-LD blocks, size-capped
        });

        Schema::table('seo_findings', function (Blueprint $table) {
            $table->unsignedTinyInteger('impact')->default(3);  // 1-5, see RulePriority
            $table->unsignedTinyInteger('effort')->default(3);  // 1-5, see RulePriority
        });

        Schema::create('ai_visibility_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('crawl_id')->nullable()->constrained('crawls')->nullOnDelete();
            $table->unsignedTinyInteger('score')->default(0);
            $table->json('breakdown')->nullable();
            $table->json('bots')->nullable();
            $table->json('llms_txt')->nullable();
            $table->json('schema')->nullable();
            $table->json('content')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_visibility_audits');

        Schema::table('seo_findings', function (Blueprint $table) {
            $table->dropColumn(['impact', 'effort']);
        });

        Schema::table('crawled_pages', function (Blueprint $table) {
            $table->dropColumn([
                'headings', 'og_tags', 'twitter_tags', 'hreflang', 'meta_viewport',
                'images', 'text_excerpt', 'internal_anchors', 'jsonld',
            ]);
        });
    }
};
