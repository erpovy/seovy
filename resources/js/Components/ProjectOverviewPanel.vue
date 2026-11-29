<script setup lang="ts">
import { ref, computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { TrendingUp, TrendingDown, Minus, Zap, CheckSquare, Check } from 'lucide-vue-next';
import Sparkline from '@/Components/Sparkline.vue';
import { useI18n } from '@/i18n';

type Group = {
    rule_code: string;
    category: string;
    title: string;
    severity: 'critical' | 'warning' | 'notice';
    impact: number;
    effort: number;
    quadrant: Quadrant;
    affected_pages_count: number;
    finding_id: number;
};
type Quadrant = 'quick_win' | 'major' | 'fill_in' | 'later';
type Overview = {
    crawl_id: number;
    seo: { score: number; delta: number | null };
    ai: { score: number | null; delta: number | null };
    categories: Array<{ key: string; score: number; critical: number; trend: number[] }>;
    matrix: Partial<Record<Quadrant, Group[]>>;
    top_actions: Group[];
};

const props = defineProps<{ overview: Overview; projectId: number; canManage: boolean }>();
const { t } = useI18n();

const quadrants: Quadrant[] = ['quick_win', 'major', 'fill_in', 'later'];
const activeQuadrant = ref<Quadrant>(quadrants.find((q) => props.overview.matrix[q]?.length) ?? 'quick_win');
const converted = ref<Set<number>>(new Set());
const severityDot: Record<string, string> = { critical: 'bg-rose-500', warning: 'bg-amber-500', notice: 'bg-indigo-500' };

const tone = (score: number | null) => (score === null ? 'text-slate-500' : score >= 80 ? 'text-emerald-400' : score >= 50 ? 'text-amber-400' : 'text-rose-400');
const rows = computed(() => props.overview.matrix[activeQuadrant.value] ?? []);

const convert = (group: Group) => {
    router.post(`/projects/${props.projectId}/findings/${group.finding_id}/convert-task`, {}, {
        preserveScroll: true,
        onSuccess: () => converted.value.add(group.finding_id),
    });
};
</script>

<template>
    <div class="space-y-6">
        <!-- Headline scores -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div v-for="metric in (['seo', 'ai'] as const)" :key="metric" class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ t(`overview.${metric}_score`) }}</span>
                <div class="mt-2 flex items-end gap-3">
                    <span class="text-5xl font-black" :class="tone(overview[metric].score)">{{ overview[metric].score ?? '—' }}</span>
                    <span class="text-sm text-slate-500 font-bold mb-1.5">/100</span>
                    <span
                        v-if="overview[metric].delta !== null"
                        class="mb-1.5 inline-flex items-center gap-1 text-xs font-semibold"
                        :class="overview[metric].delta! > 0 ? 'text-emerald-400' : overview[metric].delta! < 0 ? 'text-rose-400' : 'text-slate-400'"
                    >
                        <TrendingUp v-if="overview[metric].delta! > 0" class="w-3.5 h-3.5" />
                        <TrendingDown v-else-if="overview[metric].delta! < 0" class="w-3.5 h-3.5" />
                        <Minus v-else class="w-3.5 h-3.5" />
                        {{ overview[metric].delta! > 0 ? '+' : '' }}{{ overview[metric].delta }}
                    </span>
                </div>
                <p class="mt-2 text-[11px] text-slate-500">
                    {{ metric === 'ai' && overview.ai.score === null ? t('overview.ai_missing') : t('overview.vs_previous') }}
                </p>
            </div>
        </div>

        <!-- Category cards -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <Link
                v-for="category in overview.categories"
                :key="category.key"
                :href="category.key === 'ai' ? `/projects/${projectId}/ai-seo` : `/projects/${projectId}/crawls/${overview.crawl_id}?category=${category.key}`"
                class="p-4 rounded-2xl bg-slate-900/50 border border-slate-800/80 hover:border-indigo-500/50 transition-colors space-y-2"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-300 capitalize">{{ t(`overview.category_${category.key}`) }}</span>
                    <span v-if="category.critical" class="text-[10px] font-bold text-rose-400">{{ t('overview.critical_count', { count: category.critical }) }}</span>
                </div>
                <div class="flex items-end justify-between gap-2">
                    <span class="text-2xl font-extrabold" :class="tone(category.score)">{{ category.score }}</span>
                    <Sparkline :values="category.trend" />
                </div>
            </Link>
        </div>

        <!-- Priority matrix -->
        <div class="rounded-3xl bg-slate-900/50 border border-slate-800/80 p-6 space-y-4">
            <div>
                <h2 class="text-base font-bold text-white flex items-center gap-2">
                    <Zap class="w-5 h-5 text-amber-400" />
                    {{ t('overview.matrix_title') }}
                </h2>
                <p class="text-xs text-slate-400 mt-1">{{ t('overview.matrix_desc') }}</p>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <button
                    v-for="quadrant in quadrants"
                    :key="quadrant"
                    type="button"
                    @click="activeQuadrant = quadrant"
                    class="p-3 rounded-2xl border text-left transition-colors"
                    :class="activeQuadrant === quadrant ? 'bg-indigo-600/20 border-indigo-500/60' : 'bg-slate-950/60 border-slate-800 hover:border-slate-700'"
                >
                    <div class="text-xs font-semibold text-white">{{ t(`overview.quadrant_${quadrant}`) }}</div>
                    <div class="text-[11px] text-slate-500">{{ t(`overview.quadrant_${quadrant}_hint`) }}</div>
                    <div class="mt-1 text-lg font-extrabold text-white">{{ overview.matrix[quadrant]?.length ?? 0 }}</div>
                </button>
            </div>
            <div v-if="rows.length === 0" class="p-6 text-center text-xs text-slate-500">{{ t('overview.quadrant_empty') }}</div>
            <ul v-else class="divide-y divide-slate-800/60">
                <li v-for="group in rows" :key="group.rule_code" class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <Link :href="`/projects/${projectId}/crawls/${overview.crawl_id}?rule_code=${group.rule_code}`" class="flex items-center gap-2 min-w-0 group">
                        <span class="w-2 h-2 rounded-full shrink-0" :class="severityDot[group.severity]"></span>
                        <span class="text-sm text-white truncate group-hover:text-indigo-300">{{ group.title }}</span>
                        <span class="text-[11px] text-slate-500 shrink-0">{{ t('crawls.group_pages', { count: group.affected_pages_count }) }}</span>
                    </Link>
                    <div class="flex items-center gap-3 shrink-0 text-[11px] text-slate-400">
                        <span>{{ t('crawls.group_impact', { impact: group.impact, effort: group.effort }) }}</span>
                        <button
                            v-if="canManage"
                            type="button"
                            @click="convert(group)"
                            :disabled="converted.has(group.finding_id)"
                            class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 flex items-center gap-1 disabled:opacity-60"
                        >
                            <Check v-if="converted.has(group.finding_id)" class="w-3.5 h-3.5 text-emerald-400" />
                            <CheckSquare v-else class="w-3.5 h-3.5" />
                            {{ converted.has(group.finding_id) ? t('overview.task_created') : t('overview.convert_task') }}
                        </button>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
