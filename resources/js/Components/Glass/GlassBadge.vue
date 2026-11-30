<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'neutral' | 'success' | 'warning' | 'danger' | 'info' | 'accent' }>(), { tone: 'neutral' });

const toneClass = {
    neutral: 'bg-slate-500/10 text-slate-300 border-slate-400/20',
    success: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/25',
    warning: 'bg-amber-500/10 text-amber-400 border-amber-500/25',
    danger: 'bg-rose-500/10 text-rose-400 border-rose-500/25',
    info: 'bg-indigo-500/10 text-indigo-400 border-indigo-500/25',
    accent: 'bg-fuchsia-500/10 text-fuchsia-400 border-fuchsia-500/25',
};
</script>

<template>
    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[10px] font-bold uppercase tracking-wider whitespace-nowrap" :class="toneClass[tone]">
        <slot />
    </span>
</template>
