<script setup lang="ts">
import GlassCard from './GlassCard.vue';

defineProps<{ title?: string; description?: string; level?: 'base' | 'raised' }>();
</script>

<template>
    <GlassCard :level="level ?? 'base'" padding="none" class="overflow-hidden">
        <header v-if="title || $slots.actions" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 sm:px-6 pt-5 sm:pt-6">
            <div class="min-w-0">
                <h2 v-if="title" class="text-base font-bold text-white flex items-center gap-2">
                    <slot name="icon" />
                    {{ title }}
                </h2>
                <p v-if="description" class="text-xs text-slate-400 mt-1">{{ description }}</p>
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2 shrink-0">
                <slot name="actions" />
            </div>
        </header>
        <div v-if="$slots.default" class="p-5 sm:p-6">
            <slot />
        </div>
        <!-- Edge-to-edge content such as tables -->
        <slot name="flush" />
    </GlassCard>
</template>
