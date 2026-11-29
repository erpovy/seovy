<script setup lang="ts">
import { useI18n } from '@/i18n';

defineProps<{
    scores: Record<string, number>;
    weights: { severity: Record<string, number>; category: Record<string, number> };
}>();
const { t } = useI18n();

const barColor = (score: number) => (score >= 80 ? 'bg-emerald-500' : score >= 60 ? 'bg-amber-500' : 'bg-rose-500');
</script>

<template>
    <details v-if="Object.keys(scores).length" class="group rounded-2xl bg-slate-900/50 border border-slate-800/80 p-4">
        <summary class="cursor-pointer text-xs font-semibold text-slate-300 select-none">
            {{ t('crawls.score_how') }}
        </summary>
        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div v-for="(score, category) in scores" :key="category" class="space-y-1.5">
                <div class="flex items-baseline justify-between text-xs">
                    <span class="font-semibold text-white capitalize">{{ t(`overview.category_${category}`) }}</span>
                    <span class="text-slate-400">
                        <span class="text-white font-bold">{{ score }}</span>
                        · {{ t('crawls.score_weight', { weight: weights.category[category] ?? 0 }) }}
                    </span>
                </div>
                <div class="w-full bg-slate-950 rounded-full h-1.5 overflow-hidden">
                    <div class="h-1.5 rounded-full" :class="barColor(score)" :style="{ width: `${score}%` }"></div>
                </div>
            </div>
        </div>
        <p class="mt-4 text-[11px] text-slate-500 leading-relaxed">
            {{ t('crawls.score_formula', weights.severity) }}
        </p>
    </details>
</template>
