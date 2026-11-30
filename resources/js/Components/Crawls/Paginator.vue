<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ links: Array<{ url: string | null; label: string; active: boolean }> }>();
</script>

<template>
    <div v-if="links && links.length > 3" class="flex flex-wrap items-center justify-center gap-1 p-4 border-t border-[var(--lg-border)] bg-white/[0.02]">
        <Component
            :is="link.url ? Link : 'span'"
            v-for="(link, idx) in links"
            :key="idx"
            :href="link.url || '#'"
            v-html="link.label"
            class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all"
            :class="[
                link.active
                    ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30'
                    : link.url
                      ? 'glass-inset text-slate-300 hover:text-white glass-hover border border-[var(--lg-border)]'
                      : 'text-slate-600 cursor-not-allowed',
            ]"
            preserve-scroll
        />
    </div>
</template>
