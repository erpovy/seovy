<script setup lang="ts">
import { ref, watch } from 'vue';
import { Check, CheckCircle2, CheckSquare, Copy, ExternalLink, FileCode, Globe, Info, Lightbulb, Code2, X } from 'lucide-vue-next';
import AiAssistPanel from '@/Components/AiAssistPanel.vue';
import GlassModal from '@/Components/Glass/GlassModal.vue';
import GlassButton from '@/Components/Glass/GlassButton.vue';
import { formatEvidenceSummary, formatUrlPath, severityBadgeClass, statusBadgeClass } from '@/Components/Crawls/format';
import { useI18n } from '@/i18n';

type AffectedPage = { url: string; title: string | null; status_code: number | null };

const props = defineProps<{
    finding: any;
    projectId: number;
    crawlId: number;
    fixGuide: { lang: string; code: string } | null;
    taskCreated: boolean;
}>();
const emit = defineEmits<{ close: []; convert: [findingId: number] }>();
const { t } = useI18n();

const copiedKey = ref<string | null>(null);
const affected = ref<{ total: number; pages: AffectedPage[] } | null>(null);
const affectedError = ref(false);

const copy = (text: string, key: string) => {
    navigator.clipboard.writeText(text);
    copiedKey.value = key;
    setTimeout(() => (copiedKey.value = null), 2000);
};

// Every page this rule hit in the crawl, not just the one row that was opened
const loadAffected = async () => {
    affected.value = null;
    affectedError.value = false;
    try {
        const res = await fetch(`/projects/${props.projectId}/crawls/${props.crawlId}/rules/${props.finding.rule_code}/pages`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) throw new Error(String(res.status));
        affected.value = await res.json();
    } catch {
        affectedError.value = true;
    }
};
watch(() => props.finding.id, loadAffected, { immediate: true });
</script>

<template>
    <GlassModal :open="true" placement="right" size="lg" @close="emit('close')">
        <template #header>
                <div class="space-y-1.5 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider" :class="severityBadgeClass(finding.severity)">{{ finding.severity }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-500/15 text-slate-300 border border-[var(--lg-border)]">{{ t(`overview.category_${finding.category}`) }}</span>
                        <span class="text-[10px] font-mono text-slate-500">{{ finding.rule_code }}</span>
                    </div>
                    <h2 class="text-lg font-bold text-white">{{ finding.title }}</h2>
                </div>
        </template>
        <template #close>
                <button type="button" @click="emit('close')" :aria-label="t('crawls.close')" class="min-h-11 min-w-11 flex items-center justify-center rounded-xl glass-inset glass-hover text-slate-400 hover:text-white transition-colors">
                    <X class="w-4 h-4" />
                </button>
        </template>

            <div class="space-y-5">
                <!-- This row's page -->
                <div class="p-4 rounded-2xl glass-inset space-y-2.5">
                    <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider flex items-center gap-1.5">
                        <Globe class="w-3.5 h-3.5 text-indigo-400" /> {{ t('crawls.affected_url') }}
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="font-mono text-xs text-indigo-300 break-all select-all">{{ finding.page?.url || t('crawls.entire_site') }}</div>
                        <div v-if="finding.page?.url" class="flex items-center gap-2 flex-shrink-0">
                            <button type="button" @click="copy(finding.page.url, 'url')" class="px-2.5 py-1 rounded-lg glass-inset glass-hover text-slate-300 text-xs flex items-center gap-1">
                                <component :is="copiedKey === 'url' ? Check : Copy" class="w-3 h-3 text-indigo-400" />
                                {{ copiedKey === 'url' ? t('crawls.copied') : t('crawls.copy_url') }}
                            </button>
                            <a :href="finding.page.url" target="_blank" rel="noopener noreferrer" class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs flex items-center gap-1 font-medium">
                                {{ t('crawls.open_in_new_tab') }} <ExternalLink class="w-3 h-3" />
                            </a>
                        </div>
                    </div>
                    <div v-if="finding.page?.title" class="pt-2 border-t border-[var(--lg-border)] flex items-center justify-between gap-2 text-xs">
                        <span class="text-slate-400 truncate"><span class="font-medium text-slate-300">{{ t('crawls.page_title') }}:</span> "{{ finding.page.title }}"</span>
                        <span v-if="finding.page?.status_code" class="px-2 py-0.5 rounded text-[10px] font-mono font-bold" :class="statusBadgeClass(finding.page.status_code)">HTTP {{ finding.page.status_code }}</span>
                    </div>
                </div>

                <!-- Description -->
                <section class="space-y-1.5">
                    <h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider flex items-center gap-1.5"><Info class="w-3.5 h-3.5" /> {{ t('crawls.issue_description') }}</h4>
                    <div class="p-4 rounded-2xl glass-inset text-xs text-slate-300 leading-relaxed">{{ finding.description }}</div>
                </section>

                <!-- Evidence -->
                <section v-if="finding.evidence && Object.keys(finding.evidence).length" class="space-y-1.5">
                    <h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider flex items-center gap-1.5"><FileCode class="w-3.5 h-3.5 text-amber-400" /> {{ t('crawls.technical_evidence') }}</h4>
                    <div v-if="formatEvidenceSummary(finding, t)" class="px-3 py-2 rounded-xl glass-inset text-[11px] font-mono text-amber-300 break-words">{{ formatEvidenceSummary(finding, t) }}</div>
                    <pre class="p-4 rounded-2xl glass-inset text-[11px] font-mono text-slate-300 overflow-x-auto whitespace-pre-wrap">{{ JSON.stringify(finding.evidence, null, 2) }}</pre>
                </section>

                <!-- How to fix -->
                <section class="space-y-1.5">
                    <h4 class="text-xs font-semibold text-emerald-400 uppercase tracking-wider flex items-center gap-1.5"><Lightbulb class="w-3.5 h-3.5 text-amber-400" /> {{ t('crawls.solution_recommendation') }}</h4>
                    <div class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-xs text-emerald-300 leading-relaxed">{{ finding.recommendation }}</div>
                    <div v-if="fixGuide" class="space-y-1.5 pt-1">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] text-slate-400 flex items-center gap-1.5"><Code2 class="w-3.5 h-3.5" /> {{ t('crawls.fix_example', { lang: fixGuide.lang }) }}</span>
                            <button type="button" @click="copy(fixGuide.code, 'code')" class="text-[11px] text-slate-400 hover:text-white flex items-center gap-1">
                                <component :is="copiedKey === 'code' ? Check : Copy" class="w-3.5 h-3.5" />
                                {{ copiedKey === 'code' ? t('crawls.copied') : t('ai_assist.copy') }}
                            </button>
                        </div>
                        <pre class="p-4 rounded-xl glass-inset font-mono text-[11px] text-slate-300 overflow-x-auto whitespace-pre">{{ fixGuide.code }}</pre>
                        <p class="text-[10px] text-slate-500">{{ t('crawls.fix_placeholders') }}</p>
                    </div>
                </section>

                <!-- Every affected page for this rule -->
                <section class="space-y-1.5">
                    <h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">
                        {{ t('crawls.affected_pages_title') }}<span v-if="affected"> ({{ affected.total }})</span>
                    </h4>
                    <p v-if="affectedError" class="text-xs text-rose-400">{{ t('crawls.affected_pages_error') }}</p>
                    <p v-else-if="!affected" class="text-xs text-slate-500">{{ t('crawls.affected_pages_loading') }}</p>
                    <p v-else-if="!affected.pages.length" class="text-xs text-slate-500">{{ t('crawls.affected_pages_site') }}</p>
                    <ul v-else class="max-h-64 overflow-y-auto divide-y divide-[var(--lg-border)] rounded-2xl glass-inset">
                        <li v-for="page in affected.pages" :key="page.url" class="px-3 py-2 flex items-center justify-between gap-2 text-xs">
                            <a :href="page.url" target="_blank" rel="noopener noreferrer" class="font-mono text-indigo-300 hover:underline truncate" :title="page.url">{{ formatUrlPath(page.url) }}</a>
                            <span v-if="page.status_code" class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold shrink-0" :class="statusBadgeClass(page.status_code)">{{ page.status_code }}</span>
                        </li>
                    </ul>
                    <p v-if="affected && affected.total > affected.pages.length" class="text-[10px] text-slate-500">{{ t('crawls.affected_pages_more', { shown: affected.pages.length }) }}</p>
                </section>

                <AiAssistPanel
                    v-if="finding.crawled_page_id"
                    :key="finding.id"
                    :endpoint="`/projects/${projectId}/ai-assist/findings/${finding.id}/fix`"
                    :label="t('ai_assist.finding_fix')"
                />
            </div>

        <template #footer>
            <div class="w-full flex items-center justify-between gap-2">
                <GlassButton size="sm" @click="emit('close')">{{ t('crawls.close') }}</GlassButton>
                <GlassButton v-if="!taskCreated" size="sm" variant="primary" @click="emit('convert', finding.id)">
                    <CheckSquare class="w-3.5 h-3.5" /> {{ t('crawls.convert_task') }}
                </GlassButton>
                <span v-else class="text-xs text-emerald-400 font-semibold flex items-center gap-1.5 px-3 py-1.5 bg-emerald-500/10 border border-emerald-500/20 rounded-xl">
                    <CheckCircle2 class="w-4 h-4" /> {{ t('crawls.task_created') }}
                </span>
            </div>
        </template>
    </GlassModal>
</template>
