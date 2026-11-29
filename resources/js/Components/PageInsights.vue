<script setup lang="ts">
import { computed } from 'vue';
import { CheckCircle2, XCircle, Share2, ListTree, Sparkles } from 'lucide-vue-next';
import { useI18n } from '@/i18n';

// page_data shape from the crawler / live analysis (SeoRuleEngine + PageExtractor + AiSignals)
const props = defineProps<{ page: any }>();
const { t } = useI18n();

const og = computed<Record<string, string>>(() => props.page.og_tags ?? {});
const ogTitle = computed(() => og.value['og:title'] || props.page.title || '');
const ogDescription = computed(() => og.value['og:description'] || props.page.meta_description || '');
// Only absolute https images: a relative or http URL would not render in shares either
const ogImage = computed(() => (/^https:\/\//i.test(og.value['og:image'] ?? '') ? og.value['og:image'] : null));
const host = computed(() => {
    try {
        return new URL(props.page.url).host;
    } catch {
        return '';
    }
});

const headingLevels = computed(() => {
    const levels: Array<{ level: string; texts: string[] }> = [{ level: 'h1', texts: props.page.h1_tags ?? [] }];
    for (const level of ['h2', 'h3', 'h4', 'h5', 'h6']) {
        levels.push({ level, texts: props.page.headings?.[level] ?? [] });
    }
    return levels.filter((l) => l.texts.length);
});

const signals = computed(() => {
    const s = props.page.ai_signals;
    if (!s) return [];
    return [
        { key: 'qa', ok: s.question_headings > 0 },
        { key: 'direct_answer', ok: !!s.direct_answer },
        { key: 'list_table', ok: !!(s.has_list || s.has_table) },
        { key: 'statistics', ok: !!s.has_statistics },
        { key: 'author', ok: !!s.author },
        { key: 'date', ok: !!(s.date_published || s.date_modified) },
        { key: 'sources', ok: s.external_domains > 0 },
    ];
});
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Social share preview -->
        <div class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 space-y-3">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                <Share2 class="w-3.5 h-3.5" /> {{ t('page_insights.og_preview') }}
            </span>
            <div class="rounded-2xl overflow-hidden bg-white text-slate-900 border border-slate-200">
                <img v-if="ogImage" :src="ogImage" alt="" class="w-full aspect-[1.91/1] object-cover bg-slate-100" loading="lazy" referrerpolicy="no-referrer" />
                <div v-else class="w-full aspect-[1.91/1] bg-slate-100 flex items-center justify-center text-[11px] text-slate-400">{{ t('page_insights.og_no_image') }}</div>
                <div class="p-3 space-y-0.5">
                    <div class="text-[10px] uppercase text-slate-500">{{ host }}</div>
                    <div class="text-sm font-semibold line-clamp-2">{{ ogTitle || '—' }}</div>
                    <div class="text-xs text-slate-600 line-clamp-2">{{ ogDescription }}</div>
                </div>
            </div>
            <p v-if="!Object.keys(og).length" class="text-[11px] text-amber-300">{{ t('page_insights.og_missing') }}</p>
        </div>

        <!-- Heading outline -->
        <div class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 space-y-3">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                <ListTree class="w-3.5 h-3.5" /> {{ t('page_insights.headings') }}
            </span>
            <p v-if="!headingLevels.length" class="text-xs text-slate-500">{{ t('page_insights.no_headings') }}</p>
            <ul v-else class="space-y-2 text-xs max-h-80 overflow-y-auto">
                <li v-for="level in headingLevels" :key="level.level" class="space-y-1">
                    <div
                        v-for="(text, i) in level.texts"
                        :key="i"
                        class="flex items-start gap-2"
                        :style="{ paddingLeft: `${(Number(level.level[1]) - 1) * 12}px` }"
                    >
                        <span class="font-mono text-[10px] text-indigo-400 shrink-0 mt-0.5">{{ level.level.toUpperCase() }}</span>
                        <span class="text-slate-300">{{ text }}</span>
                    </div>
                </li>
            </ul>
        </div>

        <!-- AI quotability signals -->
        <div class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 space-y-3">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                <Sparkles class="w-3.5 h-3.5" /> {{ t('page_insights.ai_signals') }}
            </span>
            <p v-if="!signals.length" class="text-xs text-slate-500">{{ t('page_insights.no_signals') }}</p>
            <ul v-else class="space-y-1.5 text-xs">
                <li v-for="signal in signals" :key="signal.key" class="flex items-center gap-2">
                    <CheckCircle2 v-if="signal.ok" class="w-3.5 h-3.5 text-emerald-400" />
                    <XCircle v-else class="w-3.5 h-3.5 text-slate-600" />
                    <span :class="signal.ok ? 'text-slate-200' : 'text-slate-500'">{{ t(`ai_seo.signal_${signal.key}`) }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>
