<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ScoreBreakdown from '@/Components/Crawls/ScoreBreakdown.vue';
import IssueGroupsList from '@/Components/Crawls/IssueGroupsList.vue';
import FindingsTable from '@/Components/Crawls/FindingsTable.vue';
import PagesTable from '@/Components/Crawls/PagesTable.vue';
import FindingDetailPanel from '@/Components/Crawls/FindingDetailPanel.vue';
import {
    Pause,
    XCircle,
    FileSpreadsheet,
    FileText,
    ArrowLeft,
    Search,
    RefreshCw,
    X,
} from 'lucide-vue-next';
import { useI18n } from '@/i18n';

const { t } = useI18n();

const props = defineProps<{
    project: any;
    crawl: any;
    findings: {
        data: Array<any>;
        links: Array<any>;
        total: number;
        current_page?: number;
        last_page?: number;
    };
    pages: {
        data: Array<any>;
        links: Array<any>;
        total: number;
        current_page?: number;
        last_page?: number;
    };
    severityCounts: {
        critical: number;
        warning: number;
        notice: number;
    };
    filters: {
        severity?: string;
        category?: string;
        search?: string;
        status_code?: number;
        rule_code?: string;
    };
    issueGroups: Array<{
        rule_code: string;
        category: string;
        title: string;
        severity: 'critical' | 'warning' | 'notice';
        impact: number;
        effort: number;
        quadrant: 'quick_win' | 'major' | 'fill_in' | 'later';
        affected_pages_count: number;
        findings_count: number;
        finding_id: number;
        sample_urls: string[];
    }>;
    scoreWeights: {
        severity: Record<string, number>;
        category: Record<string, number>;
    };
    fixGuides: Record<string, { lang: string; code: string }>;
}>();

// Grouped view is the default; a filtered request (rule, severity, search) lands on the detailed list
const hasListFilter = !!(props.filters.rule_code || props.filters.severity || props.filters.search || props.filters.category);
const activeTab = ref<'groups' | 'findings' | 'pages'>(hasListFilter ? 'findings' : 'groups');
const categoryScores = computed<Record<string, number>>(() => props.crawl.summary?.category_scores ?? {});

const filterRule = (ruleCode?: string) => {
    router.get(
        `/projects/${props.project.id}/crawls/${props.crawl.id}`,
        { rule_code: ruleCode || undefined },
        { preserveState: false, replace: true }
    );
};
const currentStatus = ref(props.crawl.status);
const pagesCrawled = ref(props.crawl.pages_crawled);
const healthScore = ref(props.crawl.health_score);
let pollInterval: any = null;

// Search & Filter State
const searchQuery = ref(props.filters.search || '');
let searchTimeout: any = null;

// Modal & Task State
const selectedFinding = ref<any>(null);
const createdTaskFindings = ref<Set<number>>(new Set());

const checkLiveStatus = async () => {
    if (currentStatus.value !== 'running' && currentStatus.value !== 'pending') {
        if (pollInterval) clearInterval(pollInterval);
        return;
    }

    try {
        const res = await fetch(`/projects/${props.project.id}/crawls/${props.crawl.id}/status`);
        if (res.ok) {
            const data = await res.json();
            currentStatus.value = data.status;
            pagesCrawled.value = data.pages_crawled;
            healthScore.value = data.health_score;

            if (data.status === 'completed' || data.status === 'failed') {
                clearInterval(pollInterval);
                router.reload();
            }
        }
    } catch (e) {
        // Polling error silently handled
    }
};

onMounted(() => {
    if (currentStatus.value === 'running' || currentStatus.value === 'pending') {
        pollInterval = setInterval(checkLiveStatus, 2500);
    }
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
});

const pauseCrawl = () => {
    router.post(`/projects/${props.project.id}/crawls/${props.crawl.id}/pause`);
};

const cancelCrawl = () => {
    router.post(`/projects/${props.project.id}/crawls/${props.crawl.id}/cancel`);
};

const isTaskCreated = (finding: any) => {
    return (finding.tasks && finding.tasks.length > 0) || createdTaskFindings.value.has(finding.id);
};

const convertToTask = (findingId: number) => {
    router.post(`/projects/${props.project.id}/findings/${findingId}/convert-task`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            createdTaskFindings.value.add(findingId);
        }
    });
};

const applyFilters = (newSeverity?: string) => {
    const severityVal = newSeverity !== undefined ? newSeverity : props.filters.severity;
    router.get(
        `/projects/${props.project.id}/crawls/${props.crawl.id}`,
        {
            severity: severityVal || undefined,
            category: props.filters.category || undefined,
            rule_code: props.filters.rule_code || undefined,
            search: searchQuery.value.trim() || undefined,
        },
        {
            preserveState: true,
            replace: true,
        }
    );
};

const onSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 450);
};

const clearSearch = () => {
    searchQuery.value = '';
    applyFilters();
};

const filterSeverity = (sev?: string) => {
    applyFilters(sev);
};

</script>

<template>
    <AppLayout :title="`${t('crawls.report_title', { id: crawl.id })} - ${project.name}`">
        <Head :title="`${t('crawls.report_title', { id: crawl.id })} - ${project.name}`" />

        <div class="space-y-6">
            <!-- Back & Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="flex items-center space-x-3">
                    <Link :href="`/projects/${project.id}`" class="p-2 rounded-xl bg-slate-900 border border-slate-800 text-slate-400 hover:text-white transition-colors">
                        <ArrowLeft class="w-4 h-4" />
                    </Link>
                    <div>
                        <div class="flex items-center space-x-2">
                            <h1 class="text-xl sm:text-2xl font-bold text-white">{{ t('crawls.report_title', { id: crawl.id }) }}</h1>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider"
                                :class="currentStatus === 'completed' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : (currentStatus === 'running' ? 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20 animate-pulse' : 'bg-slate-800 text-slate-400')"
                            >
                                {{ currentStatus }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-400 mt-0.5 font-mono">
                            {{ project.domain }} &bull; {{ t('projects.target_limit') }}: {{ crawl.max_pages }}
                        </p>
                    </div>
                </div>

                <!-- Action Controls (Export, Pause, Cancel) -->
                <div class="flex items-center space-x-2">
                    <template v-if="currentStatus === 'running'">
                        <button
                            @click="pauseCrawl"
                            class="px-3.5 py-2 rounded-xl bg-amber-500/10 hover:bg-amber-500/20 text-amber-400 text-xs font-semibold border border-amber-500/20 flex items-center space-x-1.5 transition-all"
                        >
                            <Pause class="w-3.5 h-3.5" />
                            <span>{{ t('crawls.pause') }}</span>
                        </button>
                        <button
                            @click="cancelCrawl"
                            class="px-3.5 py-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 text-xs font-semibold border border-rose-500/20 flex items-center space-x-1.5 transition-all"
                        >
                            <XCircle class="w-3.5 h-3.5" />
                            <span>{{ t('crawls.cancel') }}</span>
                        </button>
                    </template>

                    <template v-else>
                        <a
                            :href="`/projects/${project.id}/crawls/${crawl.id}/export-csv`"
                            class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-slate-300 hover:text-white text-xs font-semibold border border-slate-800 flex items-center space-x-1.5 transition-all"
                        >
                            <FileSpreadsheet class="w-3.5 h-3.5 text-emerald-400" />
                            <span>{{ t('crawls.export_csv') }}</span>
                        </a>

                        <Link
                            :href="`/projects/${project.id}/crawls/${crawl.id}/generate-pdf`"
                            method="post"
                            as="button"
                            class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-md shadow-indigo-600/30 flex items-center space-x-1.5 transition-all"
                        >
                            <FileText class="w-3.5 h-3.5" />
                            <span>{{ t('crawls.generate_pdf') }}</span>
                        </Link>
                    </template>
                </div>
            </div>

            <!-- Live Progress Bar (if running) -->
            <div v-if="currentStatus === 'running'" class="p-4 rounded-2xl bg-indigo-500/10 border border-indigo-500/20 space-y-2">
                <div class="flex items-center justify-between text-xs font-semibold text-indigo-300">
                    <span class="flex items-center space-x-2">
                        <RefreshCw class="w-3.5 h-3.5 animate-spin text-indigo-400" />
                        <span>{{ t('crawls.live_progress') }}</span>
                    </span>
                    <span>{{ pagesCrawled }} / {{ crawl.max_pages }} (%{{ Math.round((pagesCrawled / crawl.max_pages) * 100) }})</span>
                </div>
                <div class="w-full bg-slate-950 rounded-full h-2 overflow-hidden">
                    <div
                        class="bg-indigo-500 h-2 rounded-full transition-all duration-500"
                        :style="{ width: `${Math.min(100, Math.round((pagesCrawled / crawl.max_pages) * 100))}%` }"
                    ></div>
                </div>
            </div>

            <!-- Metrics Highlight Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div class="p-5 rounded-2xl bg-slate-900/50 border border-slate-800/80">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider block">{{ t('projects.health_score') }}</span>
                    <div class="mt-2 text-2xl font-bold text-white">
                        {{ healthScore !== null ? healthScore + '%' : '—' }}
                    </div>
                </div>

                <div class="p-5 rounded-2xl bg-slate-900/50 border border-slate-800/80">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider block">{{ t('projects.pages_crawled') }}</span>
                    <div class="mt-2 text-2xl font-bold text-white">{{ pagesCrawled }}</div>
                </div>

                <div class="p-5 rounded-2xl bg-slate-900/50 border border-slate-800/80">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider block">{{ t('crawls.avg_response_time') }}</span>
                    <div class="mt-2 text-2xl font-bold text-white">{{ crawl.avg_response_time_ms ? crawl.avg_response_time_ms + ' ms' : '—' }}</div>
                </div>

                <div class="p-5 rounded-2xl bg-slate-900/50 border border-slate-800/80">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider block">{{ t('projects.critical_errors') }}</span>
                    <div class="mt-2 text-2xl font-bold text-rose-400">{{ severityCounts.critical }}</div>
                </div>
            </div>

            <!-- Category score breakdown and formula -->
            <ScoreBreakdown :scores="categoryScores" :weights="scoreWeights" />

            <!-- View Mode Switcher Tabs (Findings vs Pages) -->
            <div class="flex items-center space-x-3 border-b border-slate-800 pb-3">
                <button
                    @click="activeTab = 'groups'"
                    class="px-4 py-2 rounded-xl text-xs font-semibold transition-all"
                    :class="activeTab === 'groups' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30' : 'text-slate-400 hover:text-white bg-slate-900/60'"
                >
                    {{ t('crawls.tab_groups') }} ({{ issueGroups.length }})
                </button>
                <button
                    @click="activeTab = 'findings'"
                    class="px-4 py-2 rounded-xl text-xs font-semibold transition-all"
                    :class="activeTab === 'findings' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30' : 'text-slate-400 hover:text-white bg-slate-900/60'"
                >
                    {{ t('crawls.tab_findings') }} ({{ findings.total }})
                </button>
                <button
                    @click="activeTab = 'pages'"
                    class="px-4 py-2 rounded-xl text-xs font-semibold transition-all"
                    :class="activeTab === 'pages' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30' : 'text-slate-400 hover:text-white bg-slate-900/60'"
                >
                    {{ t('crawls.tab_pages') }} ({{ pages.total }})
                </button>
            </div>

            <!-- Issue Groups Tab: one row per rule, worst first -->
            <IssueGroupsList v-if="activeTab === 'groups'" :groups="issueGroups" @select="filterRule" />

            <!-- Findings View Tab -->
            <div v-if="activeTab === 'findings'" class="space-y-4">
                <div v-if="filters.rule_code" class="flex items-center gap-2 text-xs">
                    <span class="text-slate-400">{{ t('crawls.filter_rule') }}:</span>
                    <span class="font-mono text-white">{{ filters.rule_code }}</span>
                    <button type="button" @click="filterRule()" class="flex items-center gap-1 text-slate-400 hover:text-white">
                        <X class="w-3.5 h-3.5" /> {{ t('crawls.clear_rule_filter') }}
                    </button>
                </div>
                <!-- Search and Filters Bar -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-900/40 p-3 rounded-2xl border border-slate-800/80">
                    <!-- Severity Filter Pills -->
                    <div class="flex items-center flex-wrap gap-1.5 text-xs">
                        <button
                            @click="filterSeverity()"
                            class="px-3 py-1.5 rounded-lg border transition-all"
                            :class="!filters.severity ? 'bg-indigo-600 text-white border-indigo-500 font-semibold shadow-sm' : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-white'"
                        >
                            {{ t('crawls.filter_all') }} ({{ findings.total }})
                        </button>
                        <button
                            @click="filterSeverity('critical')"
                            class="px-3 py-1.5 rounded-lg border transition-all flex items-center space-x-1.5"
                            :class="filters.severity === 'critical' ? 'bg-rose-500/20 text-rose-300 border-rose-500/40 font-semibold' : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-rose-400'"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                            <span>{{ t('common.critical') }} ({{ severityCounts.critical }})</span>
                        </button>
                        <button
                            @click="filterSeverity('warning')"
                            class="px-3 py-1.5 rounded-lg border transition-all flex items-center space-x-1.5"
                            :class="filters.severity === 'warning' ? 'bg-amber-500/20 text-amber-300 border-amber-500/40 font-semibold' : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-amber-400'"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            <span>{{ t('common.warning') }} ({{ severityCounts.warning }})</span>
                        </button>
                        <button
                            @click="filterSeverity('notice')"
                            class="px-3 py-1.5 rounded-lg border transition-all flex items-center space-x-1.5"
                            :class="filters.severity === 'notice' ? 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40 font-semibold' : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-indigo-400'"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                            <span>{{ t('common.notice') }} ({{ severityCounts.notice }})</span>
                        </button>
                    </div>

                    <!-- Search Box -->
                    <div class="relative min-w-[240px] sm:w-72">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            type="text"
                            v-model="searchQuery"
                            @input="onSearchInput"
                            :placeholder="t('crawls.search_findings_placeholder')"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl pl-9 pr-8 py-1.5 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500"
                        />
                        <button
                            v-if="searchQuery"
                            @click="clearSearch"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-white"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>
                </div>

                <FindingsTable
                    :findings="findings"
                    :is-task-created="isTaskCreated"
                    @inspect="(finding) => (selectedFinding = finding)"
                    @convert="convertToTask"
                />
            </div>

            <!-- Pages View Tab -->
            <PagesTable v-else-if="activeTab === 'pages'" :pages="pages" />
        </div>

        <!-- Finding detail: description, evidence, how to fix (with code), every affected URL -->
        <FindingDetailPanel
            v-if="selectedFinding"
            :finding="selectedFinding"
            :project-id="project.id"
            :crawl-id="crawl.id"
            :fix-guide="fixGuides[selectedFinding.rule_code] ?? null"
            :task-created="isTaskCreated(selectedFinding)"
            @close="selectedFinding = null"
            @convert="convertToTask"
        />
    </AppLayout>
</template>
