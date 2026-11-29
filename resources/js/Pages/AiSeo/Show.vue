<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AiAssistPanel from '@/Components/AiAssistPanel.vue';
import Sparkline from '@/Components/Sparkline.vue';
import {
    Sparkles,
    Bot,
    CheckCircle2,
    XCircle,
    AlertTriangle,
    AlertCircle,
    FileText,
    Copy,
    ArrowLeft,
    Check,
    ExternalLink,
    Download,
    ShieldCheck,
    Layers,
    Plus,
    RefreshCw,
    HelpCircle,
} from 'lucide-vue-next';
import { useI18n } from '@/i18n';

type BotRow = { name: string; company: string; status: 'allowed' | 'blocked' | 'blocked_by_wildcard' | 'unknown' };
type RankedPage = { url: string; title: string | null; score: number; max: number; missing: string[] };
type Component = { label: string; score: number; max: number; losses: Array<{ reason: string; fix: string; points: number }> };

const props = defineProps<{
    project: any;
    audit: null | {
        id: number;
        crawl_id: number | null;
        score: number;
        breakdown: Record<string, Component>;
        bots: { status: 'ok' | 'unknown'; groups: { search: Record<string, BotRow>; training: Record<string, BotRow> }; robots_txt: string };
        llms_txt: { found: boolean; full_found: boolean; issues: string[]; broken_links: string[]; links: string[]; size_bytes: number; excerpt: string };
        schema: { entity: null | { type: string; name: string | null; url: string | null; logo: string | null; same_as: string[]; same_as_kinds: string[] }; phones: string[]; nap_consistent: boolean; about_page: string | null; contact_page: string | null };
        content: Record<string, any>;
        created_at: string;
    };
    latestCrawlId: number | null;
    pageRanking: { best: RankedPage[]; weakest: RankedPage[] };
    scoreHistory: Array<{ score: number; created_at: string }>;
    generatedLlmsTxt: string;
    robotsFound: boolean;
    aiRobotsBlock: string;
    mergedRobotsTxt: string;
}>();

const { t } = useI18n();

const copied = ref(false);
const copiedRobots = ref(false);
const activeRobotsTab = ref<'merged' | 'block' | 'original'>('merged');
const isAuditing = ref(false);

const scoreTone = (score: number, max = 100) => {
    const ratio = score / max;
    return ratio >= 0.8 ? 'text-emerald-400' : ratio >= 0.5 ? 'text-amber-400' : 'text-rose-400';
};
const barTone = (score: number, max: number) => {
    const ratio = score / max;
    return ratio >= 0.8 ? 'bg-emerald-500' : ratio >= 0.5 ? 'bg-amber-500' : 'bg-rose-500';
};
const auditedAt = computed(() => (props.audit ? new Date(props.audit.created_at).toLocaleString() : ''));
const training = computed(() => props.audit?.bots.groups.training ?? {});
const trainingBlocked = computed(() => Object.values(training.value).filter((b) => b.status !== 'allowed' && b.status !== 'unknown').length);

const runAudit = () => {
    isAuditing.value = true;
    router.post(`/projects/${props.project.id}/ai-seo/audit`, {}, {
        preserveScroll: true,
        onFinish: () => {
            isAuditing.value = false;
        },
    });
};

const download = (text: string, filename: string) => {
    const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
};

const flash = (flag: typeof copied) => {
    flag.value = true;
    setTimeout(() => (flag.value = false), 2000);
};

const robotsText = computed(() =>
    activeRobotsTab.value === 'block' ? props.aiRobotsBlock : activeRobotsTab.value === 'original' ? props.audit?.bots.robots_txt ?? '' : props.mergedRobotsTxt
);

const copyRobots = () => {
    navigator.clipboard.writeText(robotsText.value);
    flash(copiedRobots);
};

const copyLlms = () => {
    navigator.clipboard.writeText(props.generatedLlmsTxt);
    flash(copied);
};
</script>

<template>
    <AppLayout :title="`${t('ai_seo.title')} (GEO) - ${project.name}`">
        <Head :title="`${t('ai_seo.title')} (GEO) - ${project.name}`" />

        <div class="space-y-8">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-6 rounded-3xl bg-slate-900/60 border border-slate-800/80">
                <div class="flex items-center space-x-4">
                    <Link :href="`/projects/${project.id}`" class="p-2.5 rounded-2xl bg-slate-800/60 border border-slate-700/60 text-slate-400 hover:text-white transition-colors">
                        <ArrowLeft class="w-4 h-4" />
                    </Link>
                    <div>
                        <div class="flex items-center space-x-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-fuchsia-500/10 text-fuchsia-400 border border-fuchsia-500/20 text-[10px] font-bold uppercase tracking-wider">
                                {{ t('ai_seo.badge') }}
                            </span>
                            <h1 class="text-2xl font-bold text-white">{{ t('ai_seo.title') }}</h1>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">{{ t('ai_seo.subtitle') }}</p>
                        <p v-if="audit" class="text-[11px] text-slate-500 mt-1">{{ t('ai_seo.audited_at', { date: auditedAt }) }}</p>
                    </div>
                </div>

                <div class="flex items-center space-x-2">
                    <button
                        type="button"
                        @click="runAudit"
                        :disabled="isAuditing || !latestCrawlId"
                        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold flex items-center space-x-2 transition-all shadow-md shadow-indigo-600/30 disabled:opacity-50"
                    >
                        <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': isAuditing }" />
                        <span>{{ audit ? t('ai_seo.reaudit') : t('ai_seo.run_audit') }}</span>
                    </button>
                    <a
                        :href="`https://${project.domain}/robots.txt`"
                        target="_blank"
                        rel="noopener"
                        class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white text-xs font-medium flex items-center space-x-1.5 transition-all border border-slate-700/60"
                    >
                        <span>robots.txt</span>
                        <ExternalLink class="w-3 h-3" />
                    </a>
                </div>
            </div>

            <!-- Empty state -->
            <div v-if="!audit" class="p-10 rounded-3xl bg-slate-900/50 border border-slate-800/80 text-center space-y-2">
                <Sparkles class="w-8 h-8 text-fuchsia-400 mx-auto" />
                <p class="text-sm font-semibold text-white">{{ t('ai_seo.no_audit_title') }}</p>
                <p class="text-xs text-slate-400">{{ latestCrawlId ? t('ai_seo.no_audit_desc') : t('ai_seo.no_crawl_desc') }}</p>
            </div>

            <template v-else>
                <!-- Score + components -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ t('ai_seo.readiness_score') }}</span>
                            <div class="mt-3 flex items-baseline gap-1">
                                <span class="text-6xl font-black" :class="scoreTone(audit.score)">{{ audit.score }}</span>
                                <span class="text-lg text-slate-500 font-bold">/100</span>
                            </div>
                        </div>
                        <div v-if="scoreHistory.length > 1" class="mt-4 space-y-1">
                            <span class="text-[11px] text-slate-500">{{ t('ai_seo.score_history') }}</span>
                            <Sparkline :values="scoreHistory.map((h) => h.score)" :width="220" :height="40" />
                        </div>
                        <p class="mt-4 text-[11px] text-slate-500 leading-relaxed">{{ t('ai_seo.score_explain') }}</p>
                    </div>

                    <div class="lg:col-span-2 p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 space-y-4">
                        <details v-for="(component, key) in audit.breakdown" :key="key" class="group">
                            <summary class="cursor-pointer list-none space-y-1.5">
                                <div class="flex items-baseline justify-between text-xs">
                                    <span class="font-semibold text-white">{{ component.label }}</span>
                                    <span class="text-slate-400">
                                        <span class="font-bold" :class="scoreTone(component.score, component.max)">{{ component.score }}</span>/{{ component.max }}
                                    </span>
                                </div>
                                <div class="w-full bg-slate-950 rounded-full h-1.5 overflow-hidden">
                                    <div class="h-1.5 rounded-full" :class="barTone(component.score, component.max)" :style="{ width: `${(component.score / component.max) * 100}%` }"></div>
                                </div>
                            </summary>
                            <ul v-if="component.losses.length" class="mt-3 space-y-2">
                                <li v-for="(loss, i) in component.losses" :key="i" class="p-3 rounded-xl bg-slate-950/60 border border-slate-800/80 text-[11px] space-y-1">
                                    <div class="flex justify-between gap-3">
                                        <span class="text-slate-300">{{ loss.reason }}</span>
                                        <span class="text-rose-400 font-bold shrink-0">−{{ loss.points }}</span>
                                    </div>
                                    <div class="text-emerald-300/90">→ {{ loss.fix }}</div>
                                </li>
                            </ul>
                            <p v-else class="mt-3 text-[11px] text-emerald-400">{{ t('ai_seo.component_full') }}</p>
                        </details>
                    </div>
                </div>

                <!-- AI bots by group -->
                <div class="rounded-3xl bg-slate-900/50 border border-slate-800/80 p-6 space-y-5">
                    <div>
                        <h2 class="text-base font-bold text-white flex items-center space-x-2">
                            <Bot class="w-5 h-5 text-indigo-400" />
                            <span>{{ t('ai_seo.bots_permission_title') }}</span>
                        </h2>
                        <p v-if="audit.bots.status === 'unknown'" class="mt-2 text-xs text-amber-300 flex items-center gap-1.5">
                            <AlertTriangle class="w-3.5 h-3.5" /> {{ t('ai_seo.robots_unknown') }}
                        </p>
                    </div>

                    <div v-for="group in (['search', 'training'] as const)" :key="group" class="space-y-2">
                        <div>
                            <h3 class="text-sm font-semibold text-white">{{ t(`ai_seo.group_${group}_title`) }}</h3>
                            <p class="text-[11px] text-slate-400">{{ t(`ai_seo.group_${group}_desc`) }}</p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                            <div v-for="(bot, agent) in audit.bots.groups[group]" :key="agent" class="p-3 rounded-xl bg-slate-950/60 border border-slate-800/80 flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0">
                                    <div class="font-mono font-bold text-white truncate">{{ agent }}</div>
                                    <div class="text-[11px] text-slate-500 truncate">{{ bot.name }} · {{ bot.company }}</div>
                                </div>
                                <span v-if="bot.status === 'allowed'" class="shrink-0 inline-flex items-center gap-1 text-emerald-400 font-semibold text-[11px]">
                                    <CheckCircle2 class="w-3.5 h-3.5" /> {{ t('ai_seo.status_allowed') }}
                                </span>
                                <span v-else-if="bot.status === 'unknown'" class="shrink-0 inline-flex items-center gap-1 text-slate-400 font-semibold text-[11px]">
                                    <HelpCircle class="w-3.5 h-3.5" /> {{ t('common.unknown') }}
                                </span>
                                <span
                                    v-else
                                    class="shrink-0 inline-flex items-center gap-1 font-semibold text-[11px]"
                                    :class="group === 'search' ? 'text-rose-400' : 'text-slate-300'"
                                    :title="bot.status === 'blocked_by_wildcard' ? t('ai_seo.blocked_by_wildcard') : ''"
                                >
                                    <XCircle class="w-3.5 h-3.5" /> {{ t('ai_seo.status_blocked') }}
                                </span>
                            </div>
                        </div>
                    </div>
                    <p v-if="trainingBlocked > 0" class="text-[11px] text-slate-500">{{ t('ai_seo.training_blocked_note', { count: trainingBlocked }) }}</p>
                </div>

                <!-- Entity + llms.txt status -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 space-y-3 text-xs">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ t('ai_seo.entity_title') }}</span>
                        <template v-if="audit.schema.entity">
                            <div class="flex justify-between"><span class="text-slate-400">{{ t('ai_seo.entity_type') }}</span><span class="text-white font-semibold">{{ audit.schema.entity.type }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-slate-400">name</span><span class="text-white truncate">{{ audit.schema.entity.name || '—' }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-slate-400">url</span><span class="text-white truncate">{{ audit.schema.entity.url || '—' }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-slate-400">logo</span><span :class="audit.schema.entity.logo ? 'text-emerald-400' : 'text-rose-400'">{{ audit.schema.entity.logo ? '✓' : '—' }}</span></div>
                            <div class="flex justify-between gap-3"><span class="text-slate-400">sameAs</span><span class="text-white">{{ audit.schema.entity.same_as.length }} ({{ audit.schema.entity.same_as_kinds.join(', ') || '—' }})</span></div>
                        </template>
                        <p v-else class="text-rose-400">{{ t('ai_seo.entity_missing') }}</p>
                        <div class="pt-2 border-t border-slate-800/80 space-y-1.5">
                            <div class="flex justify-between"><span class="text-slate-400">{{ t('ai_seo.about_page') }}</span><span :class="audit.schema.about_page ? 'text-emerald-400' : 'text-rose-400'">{{ audit.schema.about_page ? '✓' : '—' }}</span></div>
                            <div class="flex justify-between"><span class="text-slate-400">{{ t('ai_seo.contact_page') }}</span><span :class="audit.schema.contact_page ? 'text-emerald-400' : 'text-rose-400'">{{ audit.schema.contact_page ? '✓' : '—' }}</span></div>
                            <div class="flex justify-between"><span class="text-slate-400">{{ t('ai_seo.nap') }}</span><span :class="audit.schema.nap_consistent ? 'text-emerald-400' : 'text-amber-400'">{{ audit.schema.phones.length ? audit.schema.phones.join(' / ') : '—' }}</span></div>
                        </div>
                        <AiAssistPanel :endpoint="`/projects/${project.id}/ai-assist/organization-schema`" :label="t('ai_assist.organization_schema')" />

                    </div>

                    <div class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 space-y-3 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ t('ai_seo.llms_standard') }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="audit.llms_txt.found ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-rose-500/10 text-rose-400 border border-rose-500/20'">
                                {{ audit.llms_txt.found ? t('ai_seo.llms_present') : t('ai_seo.llms_missing') }}
                            </span>
                        </div>
                        <p class="text-slate-400">{{ t('ai_seo.llms_desc') }}</p>
                        <ul v-if="audit.llms_txt.found" class="space-y-1">
                            <li v-for="issue in audit.llms_txt.issues" :key="issue" class="text-amber-300">• {{ issue }}</li>
                            <li v-for="link in audit.llms_txt.broken_links" :key="link" class="text-rose-400 truncate">✗ {{ link }}</li>
                            <li v-if="!audit.llms_txt.issues.length && !audit.llms_txt.broken_links.length" class="text-emerald-400">{{ t('ai_seo.llms_valid', { links: audit.llms_txt.links.length }) }}</li>
                        </ul>
                        <div class="text-slate-500">llms-full.txt: {{ audit.llms_txt.full_found ? '✓' : '—' }}</div>
                    </div>
                </div>

                <!-- Most and least quotable pages -->
                <div v-if="pageRanking.best.length || pageRanking.weakest.length" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div v-for="list in (['best', 'weakest'] as const)" :key="list" class="p-6 rounded-3xl bg-slate-900/50 border border-slate-800/80 space-y-3">
                        <div>
                            <h3 class="text-sm font-semibold text-white">{{ t(`ai_seo.ranking_${list}`) }}</h3>
                            <p class="text-[11px] text-slate-500">{{ t('ai_seo.ranking_desc') }}</p>
                        </div>
                        <p v-if="!pageRanking[list].length" class="text-xs text-slate-500">{{ t('ai_seo.ranking_empty') }}</p>
                        <ul v-else class="space-y-2">
                            <li v-for="row in pageRanking[list]" :key="row.url" class="p-3 rounded-xl bg-slate-950/60 border border-slate-800/80 text-xs space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <Link :href="`/projects/${project.id}/on-page?url=${encodeURIComponent(row.url)}`" class="text-white truncate hover:text-indigo-300">{{ row.title || row.url }}</Link>
                                    <span class="font-bold shrink-0" :class="scoreTone(row.score, row.max)">{{ row.score }}/{{ row.max }}</span>
                                </div>
                                <div v-if="row.missing.length" class="flex flex-wrap gap-1">
                                    <span v-for="signal in row.missing" :key="signal" class="px-1.5 py-0.5 rounded bg-slate-800 text-[10px] text-slate-400">− {{ t(`ai_seo.signal_${signal}`) }}</span>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- robots.txt helper -->
                <div class="rounded-3xl bg-slate-900/50 border border-slate-800/80 p-6 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <div class="flex items-center space-x-2.5">
                                <ShieldCheck class="w-5 h-5 text-emerald-400" />
                                <h2 class="text-base font-bold text-white">{{ t('ai_seo.merger_title') }}</h2>
                            </div>
                            <p class="text-xs text-slate-400 mt-1">{{ t('ai_seo.merger_desc') }}</p>
                        </div>
                        <div class="flex items-center flex-wrap gap-2">
                            <button @click="copyRobots" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-xs transition-all flex items-center space-x-1.5">
                                <Check v-if="copiedRobots" class="w-3.5 h-3.5 text-emerald-300" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{ copiedRobots ? t('common.copied') : t('ai_seo.copy_merged') }}</span>
                            </button>
                            <button
                                @click="download(robotsText, activeRobotsTab === 'block' ? 'robots-ai-block.txt' : 'robots.txt')"
                                class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 font-semibold text-xs transition-all flex items-center space-x-1.5"
                            >
                                <Download class="w-3.5 h-3.5 text-indigo-400" />
                                <span>{{ t('ai_seo.download_file') }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2 border-b border-slate-800 pb-3">
                        <button @click="activeRobotsTab = 'merged'" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold flex items-center space-x-1.5" :class="activeRobotsTab === 'merged' ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white bg-slate-800/50'">
                            <Layers class="w-3.5 h-3.5" /><span>{{ t('ai_seo.tab_merged') }}</span>
                        </button>
                        <button @click="activeRobotsTab = 'block'" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold flex items-center space-x-1.5" :class="activeRobotsTab === 'block' ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white bg-slate-800/50'">
                            <Plus class="w-3.5 h-3.5" /><span>{{ t('ai_seo.tab_block') }}</span>
                        </button>
                        <button v-if="robotsFound" @click="activeRobotsTab = 'original'" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold flex items-center space-x-1.5" :class="activeRobotsTab === 'original' ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white bg-slate-800/50'">
                            <FileText class="w-3.5 h-3.5" /><span>{{ t('ai_seo.tab_original') }}</span>
                        </button>
                    </div>
                    <pre class="p-5 rounded-2xl bg-slate-950 border border-slate-800 text-xs font-mono text-slate-300 overflow-x-auto whitespace-pre-wrap leading-relaxed max-h-[380px]">{{ robotsText }}</pre>
                </div>

                <!-- llms.txt generator from real pages -->
                <div class="rounded-3xl bg-slate-900/50 border border-slate-800/80 p-6 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-white flex items-center space-x-2">
                                <Sparkles class="w-5 h-5 text-fuchsia-400" />
                                <span>{{ t('ai_seo.llms_title') }}</span>
                            </h2>
                            <p class="text-xs text-slate-400 mt-1">{{ t('ai_seo.llms_generated_desc') }}</p>
                        </div>
                        <div class="flex items-center space-x-2">
                            <button type="button" @click="download(generatedLlmsTxt, 'llms.txt')" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold text-xs flex items-center space-x-1.5 border border-slate-700/60">
                                <Download class="w-3.5 h-3.5 text-indigo-400" /><span>{{ t('ai_seo.download_llms', {}, 'llms.txt') }}</span>
                            </button>
                            <button type="button" @click="copyLlms" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-xs flex items-center space-x-1.5">
                                <Check v-if="copied" class="w-3.5 h-3.5 text-emerald-300" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{ copied ? t('common.copied') : t('ai_seo.copy_template') }}</span>
                            </button>
                        </div>
                    </div>
                    <pre class="p-5 rounded-2xl bg-slate-950 border border-slate-800 text-xs font-mono text-slate-300 overflow-x-auto whitespace-pre-wrap leading-relaxed max-h-[420px]">{{ generatedLlmsTxt }}</pre>
                    <AiAssistPanel :endpoint="`/projects/${project.id}/ai-assist/llms-txt`" :label="t('ai_assist.llms_txt')" />
                    <div class="p-4 rounded-2xl bg-indigo-500/5 border border-indigo-500/20 text-[11px] flex items-start space-x-3 text-slate-400">
                        <AlertCircle class="w-4 h-4 text-indigo-400 shrink-0 mt-0.5" />
                        <p>{{ t('ai_seo.utf8_hint') }} <code class="text-indigo-300 font-mono">AddCharset UTF-8 .txt</code></p>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
