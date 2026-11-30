<script setup lang="ts">
import { ExternalLink } from 'lucide-vue-next';
import Paginator from '@/Components/Crawls/Paginator.vue';
import { useI18n } from '@/i18n';

defineProps<{ pages: { data: Array<any>; links: Array<any> } }>();
const { t } = useI18n();
</script>

<template>
    <div class="rounded-3xl bg-slate-900/50 border border-slate-800/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950/70 text-slate-400 border-b border-slate-800 font-semibold uppercase tracking-wider text-[11px]">
                    <tr>
                        <th class="p-4">{{ t('crawls.col_url') }}</th>
                        <th class="p-4">{{ t('crawls.col_status') }}</th>
                        <th class="p-4">{{ t('crawls.col_load_time') }}</th>
                        <th class="p-4">{{ t('crawls.col_words') }}</th>
                        <th class="p-4">{{ t('crawls.col_depth') }}</th>
                        <th class="p-4 text-right">{{ t('crawls.col_indexable') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    <tr v-for="page in pages.data" :key="page.id" class="hover:bg-slate-800/20">
                        <td class="p-4">
                            <div class="font-medium text-white truncate max-w-md">{{ page.title || page.path }}</div>
                            <a
                                :href="page.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-[11px] text-indigo-400 hover:underline font-mono truncate max-w-md flex items-center space-x-1 mt-0.5"
                            >
                                <span class="truncate">{{ page.url }}</span>
                                <ExternalLink class="w-3 h-3 flex-shrink-0" />
                            </a>
                        </td>
                        <td class="p-4">
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold"
                                :class="page.status_code === 200 ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-amber-500/10 text-amber-400 border border-amber-500/20'"
                            >
                                {{ page.status_code }}
                            </span>
                        </td>
                        <td class="p-4 text-slate-400 font-mono">{{ page.response_time_ms }} ms</td>
                        <td class="p-4 text-slate-400">{{ page.word_count }}</td>
                        <td class="p-4 text-slate-400 font-mono">{{ page.depth }}</td>
                        <td class="p-4 text-right">
                            <span :class="page.is_indexable ? 'text-emerald-400 font-semibold' : 'text-slate-500'">
                                {{ page.is_indexable ? t('common.yes') : t('common.no') }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Paginator :links="pages.links" />
    </div>
</template>
