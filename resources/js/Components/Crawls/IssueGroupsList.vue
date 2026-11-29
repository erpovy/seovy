<script setup lang="ts">
import { useI18n } from '@/i18n';

type Group = {
    rule_code: string;
    category: string;
    title: string;
    severity: 'critical' | 'warning' | 'notice';
    impact: number;
    effort: number;
    quadrant: 'quick_win' | 'major' | 'fill_in' | 'later';
    affected_pages_count: number;
    sample_urls: string[];
};

defineProps<{ groups: Group[] }>();
const emit = defineEmits<{ select: [ruleCode: string] }>();
const { t } = useI18n();

const severityDot: Record<string, string> = { critical: 'bg-rose-500', warning: 'bg-amber-500', notice: 'bg-indigo-500' };
const path = (url: string) => {
    try {
        const u = new URL(url);
        return u.pathname + u.search;
    } catch {
        return url;
    }
};
</script>

<template>
    <div class="space-y-2">
        <div v-if="groups.length === 0" class="p-8 text-center text-xs text-slate-500 rounded-2xl bg-slate-900/40 border border-slate-800/80">
            {{ t('crawls.groups_empty') }}
        </div>
        <button
            v-for="group in groups"
            :key="group.rule_code"
            type="button"
            @click="emit('select', group.rule_code)"
            class="w-full text-left p-4 rounded-2xl bg-slate-900/50 border border-slate-800/80 hover:border-indigo-500/50 focus:outline-none focus-visible:border-indigo-500 transition-colors"
        >
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-2 h-2 rounded-full shrink-0" :class="severityDot[group.severity]"></span>
                    <span class="font-semibold text-sm text-white truncate">{{ group.title }}</span>
                    <span class="text-[10px] font-mono text-slate-500 shrink-0">{{ group.rule_code }}</span>
                </div>
                <div class="flex items-center gap-3 text-[11px] text-slate-400 shrink-0">
                    <span v-if="group.quadrant === 'quick_win'" class="px-2 py-0.5 rounded-full bg-amber-500/10 text-amber-300">{{ t('overview.quadrant_quick_win') }}</span>
                    <span class="px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">{{ t(`overview.category_${group.category}`) }}</span>
                    <span>{{ t('crawls.group_impact', { impact: group.impact, effort: group.effort }) }}</span>
                    <span class="font-bold text-white">{{ t('crawls.group_pages', { count: group.affected_pages_count }) }}</span>
                </div>
            </div>
            <div v-if="group.sample_urls.length" class="mt-2 flex flex-wrap gap-1.5">
                <span v-for="url in group.sample_urls" :key="url" class="text-[11px] text-slate-500 truncate max-w-xs">{{ path(url) }}</span>
            </div>
        </button>
    </div>
</template>
