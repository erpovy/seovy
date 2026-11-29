<script setup lang="ts">
import { ref, computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Sparkles, Copy, Check, Loader2 } from 'lucide-vue-next';
import { useI18n } from '@/i18n';

type AiResult = {
    title: string;
    items: Array<{ label?: string; text: string }>;
    note?: string;
    code?: string;
    code_label?: string;
};

const props = defineProps<{ endpoint: string; label: string }>();
const { t } = useI18n();
const page = usePage<{ ai_assist?: { enabled: boolean; remaining_tokens: number } }>();

const aiAssist = computed(() => page.props.ai_assist ?? { enabled: false, remaining_tokens: 0 });
const remaining = ref<number | null>(null);
const loading = ref(false);
const error = ref('');
const result = ref<AiResult | null>(null);
const copiedKey = ref<string | null>(null);

const remainingTokens = computed(() => remaining.value ?? aiAssist.value.remaining_tokens);

const run = async () => {
    // Spending tokens is the user's call: confirm with the remaining budget before every request
    if (!window.confirm(t('ai_assist.confirm', { remaining: remainingTokens.value.toLocaleString() }))) return;
    loading.value = true;
    error.value = '';
    try {
        const response = await fetch(props.endpoint, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content || '',
            },
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) {
            error.value = data.message || t('ai_assist.failed');
            return;
        }
        result.value = data.result;
        remaining.value = data.remaining_tokens;
    } catch {
        error.value = t('ai_assist.failed');
    } finally {
        loading.value = false;
    }
};

const copy = (text: string, key: string) => {
    navigator.clipboard.writeText(text);
    copiedKey.value = key;
    setTimeout(() => (copiedKey.value = null), 2000);
};
</script>

<template>
    <div class="space-y-3">
        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                @click="run"
                :disabled="!aiAssist.enabled || loading"
                class="px-3.5 py-2 rounded-xl bg-fuchsia-600 hover:bg-fuchsia-500 text-white font-semibold text-xs flex items-center gap-1.5 transition-all disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <Loader2 v-if="loading" class="w-3.5 h-3.5 animate-spin" />
                <Sparkles v-else class="w-3.5 h-3.5" />
                <span>{{ label }}</span>
            </button>
            <span v-if="!aiAssist.enabled" class="text-[11px] text-slate-500">{{ t('ai_assist.disabled') }}</span>
            <span v-else class="text-[11px] text-slate-500">{{ t('ai_assist.remaining', { remaining: remainingTokens.toLocaleString() }) }}</span>
        </div>

        <p v-if="error" class="text-xs text-rose-400">{{ error }}</p>

        <div v-if="result" class="p-4 rounded-2xl bg-slate-950/60 border border-fuchsia-500/20 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <span class="font-semibold text-fuchsia-300">{{ result.title }}</span>
                <span class="text-[10px] text-slate-500">{{ t('ai_assist.review_note') }}</span>
            </div>
            <ul v-if="result.items.length" class="space-y-2">
                <li v-for="(item, i) in result.items" :key="i" class="p-3 rounded-xl bg-slate-900/70 border border-slate-800 flex justify-between gap-3">
                    <div class="space-y-1 min-w-0">
                        <div v-if="item.label" class="font-semibold text-white">{{ item.label }}</div>
                        <div class="text-slate-300 break-words">{{ item.text }}</div>
                    </div>
                    <button type="button" @click="copy(item.text, `item-${i}`)" class="shrink-0 text-slate-400 hover:text-white" :aria-label="t('common.copied')">
                        <Check v-if="copiedKey === `item-${i}`" class="w-3.5 h-3.5 text-emerald-400" />
                        <Copy v-else class="w-3.5 h-3.5" />
                    </button>
                </li>
            </ul>
            <p v-if="result.note" class="text-[11px] text-slate-400">{{ result.note }}</p>
            <div v-if="result.code" class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] text-slate-400">{{ result.code_label }}</span>
                    <button type="button" @click="copy(result.code, 'code')" class="flex items-center gap-1 text-[11px] text-slate-400 hover:text-white">
                        <Check v-if="copiedKey === 'code'" class="w-3.5 h-3.5 text-emerald-400" />
                        <Copy v-else class="w-3.5 h-3.5" />
                        {{ copiedKey === 'code' ? t('common.copied') : t('ai_assist.copy') }}
                    </button>
                </div>
                <pre class="p-4 rounded-xl bg-slate-950 border border-slate-800 font-mono text-[11px] text-slate-300 overflow-x-auto whitespace-pre-wrap max-h-80">{{ result.code }}</pre>
            </div>
        </div>
    </div>
</template>
