<script setup lang="ts">
import { AlertCircle, CheckCircle2, ExternalLink, Eye, FileCode, Lightbulb } from 'lucide-vue-next';
import Paginator from '@/Components/Crawls/Paginator.vue';
import { formatEvidenceSummary, formatUrlPath, severityBadgeClass, statusBadgeClass } from '@/Components/Crawls/format';
import { useI18n } from '@/i18n';

defineProps<{
    findings: { data: Array<any>; links: Array<any> };
    isTaskCreated: (finding: any) => boolean;
}>();
const emit = defineEmits<{ inspect: [finding: any]; convert: [findingId: number] }>();
const { t } = useI18n();
</script>

<template>
    <div class="rounded-3xl bg-slate-900/50 border border-slate-800/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950/70 text-slate-400 border-b border-slate-800 font-semibold uppercase tracking-wider text-[11px]">
                    <tr>
                        <th class="p-4 w-72">{{ t('crawls.col_issue') }}</th>
                        <th class="p-4 w-80">{{ t('crawls.col_affected_page') }}</th>
                        <th class="p-4 min-w-[240px]">{{ t('crawls.col_evidence') }}</th>
                        <th class="p-4 w-28">{{ t('crawls.col_category') }}</th>
                        <th class="p-4 text-right w-44">{{ t('crawls.col_action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    <tr v-if="findings.data.length === 0">
                        <td colspan="5" class="p-12 text-center text-slate-500">
                            <AlertCircle class="w-8 h-8 mx-auto mb-2 text-slate-600" />
                            <div class="text-sm font-medium text-slate-400">{{ t('crawls.no_issues') }}</div>
                        </td>
                    </tr>
                    <tr v-for="finding in findings.data" :key="finding.id" class="hover:bg-slate-800/30 transition-colors group">
                        <td class="p-4 align-top">
                            <div class="flex items-center space-x-2 mb-1.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider" :class="severityBadgeClass(finding.severity)">
                                    {{ finding.severity }}
                                </span>
                                <span class="text-[10px] font-mono text-slate-500 uppercase">{{ finding.rule_code }}</span>
                            </div>
                            <div class="font-semibold text-white text-sm leading-snug group-hover:text-indigo-300 transition-colors">{{ finding.title }}</div>
                        </td>

                        <td class="p-4 align-top">
                            <div class="space-y-1.5">
                                <div class="flex items-center space-x-2">
                                    <a
                                        v-if="finding.page?.url"
                                        :href="finding.page.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center space-x-1 font-mono text-xs text-indigo-400 hover:text-indigo-300 hover:underline max-w-[240px] truncate"
                                        :title="finding.page.url"
                                    >
                                        <span class="truncate">{{ formatUrlPath(finding.page.url) }}</span>
                                        <ExternalLink class="w-3 h-3 flex-shrink-0 text-slate-500 group-hover:text-indigo-400" />
                                    </a>
                                    <span v-else class="text-xs text-slate-500 italic">{{ t('crawls.entire_site') }}</span>
                                    <span v-if="finding.page?.status_code" class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold flex-shrink-0" :class="statusBadgeClass(finding.page.status_code)">
                                        {{ finding.page.status_code }}
                                    </span>
                                </div>
                                <div v-if="finding.page?.title" class="text-[11px] text-slate-400 flex items-start space-x-1.5 max-w-[260px]" :title="finding.page.title">
                                    <FileCode class="w-3 h-3 text-slate-500 mt-0.5 flex-shrink-0" />
                                    <span class="truncate font-medium text-slate-300">"{{ finding.page.title }}"</span>
                                </div>
                            </div>
                        </td>

                        <td class="p-4 align-top">
                            <div class="space-y-1.5">
                                <div v-if="formatEvidenceSummary(finding, t)" class="inline-block px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-800 text-[11px] font-mono text-slate-300">
                                    {{ formatEvidenceSummary(finding, t) }}
                                </div>
                                <div v-if="finding.recommendation" class="text-[11px] text-slate-400 line-clamp-2 leading-relaxed flex items-start space-x-1">
                                    <Lightbulb class="w-3 h-3 text-amber-400/80 mt-0.5 flex-shrink-0" />
                                    <span>{{ finding.recommendation }}</span>
                                </div>
                            </div>
                        </td>

                        <td class="p-4 align-top">
                            <span class="px-2.5 py-1 rounded-lg bg-slate-800/80 text-slate-300 text-[11px] font-medium border border-slate-700/50">
                                {{ t(`overview.category_${finding.category}`) }}
                            </span>
                        </td>

                        <td class="p-4 align-top text-right">
                            <div class="flex items-center justify-end space-x-2">
                                <button
                                    type="button"
                                    @click="emit('inspect', finding)"
                                    class="px-2.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700/80 font-medium text-xs flex items-center space-x-1 transition-all"
                                >
                                    <Eye class="w-3.5 h-3.5 text-indigo-400" />
                                    <span>{{ t('crawls.inspect') }}</span>
                                </button>
                                <button
                                    v-if="!isTaskCreated(finding)"
                                    type="button"
                                    @click="emit('convert', finding.id)"
                                    class="px-2.5 py-1.5 rounded-xl bg-indigo-600/10 hover:bg-indigo-600/20 text-indigo-300 border border-indigo-500/20 font-semibold text-xs transition-colors whitespace-nowrap"
                                >
                                    {{ t('crawls.convert_task') }}
                                </button>
                                <span v-else class="text-[11px] text-emerald-400 font-semibold flex items-center space-x-1 px-2 py-1 bg-emerald-500/10 border border-emerald-500/20 rounded-xl">
                                    <CheckCircle2 class="w-3.5 h-3.5" />
                                    <span>{{ t('crawls.task_created') }}</span>
                                </span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Paginator :links="findings.links" />
    </div>
</template>
