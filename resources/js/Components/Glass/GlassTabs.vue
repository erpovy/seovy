<script setup lang="ts" generic="T extends string">
import { ref } from 'vue';

const props = defineProps<{ tabs: Array<{ key: T; label: string; count?: number }>; label?: string }>();
const model = defineModel<T>({ required: true });
const buttons = ref<HTMLButtonElement[]>([]);

// Roving focus: arrow keys move between tabs (WAI-ARIA tabs pattern)
const onKey = (e: KeyboardEvent, index: number) => {
    const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
    if (!step) return;
    e.preventDefault();
    const next = (index + step + props.tabs.length) % props.tabs.length;
    model.value = props.tabs[next].key;
    buttons.value[next]?.focus();
};
</script>

<template>
    <div role="tablist" :aria-label="label" class="glass inline-flex max-w-full overflow-x-auto gap-1 p-1 rounded-[var(--lg-radius)]">
        <button
            v-for="(tab, index) in tabs"
            :key="tab.key"
            ref="buttons"
            type="button"
            role="tab"
            :aria-selected="model === tab.key"
            :tabindex="model === tab.key ? 0 : -1"
            class="min-h-9 px-3.5 rounded-[var(--lg-radius-sm)] text-xs font-semibold whitespace-nowrap flex items-center gap-1.5 transition-colors"
            :class="model === tab.key ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30' : 'glass-hover text-slate-400 hover:text-white'"
            @click="model = tab.key"
            @keydown="onKey($event, index)"
        >
            {{ tab.label }}
            <span v-if="tab.count !== undefined" class="px-1.5 rounded-full text-[10px]" :class="model === tab.key ? 'bg-white/20' : 'bg-slate-500/15'">{{ tab.count }}</span>
        </button>
    </div>
</template>
