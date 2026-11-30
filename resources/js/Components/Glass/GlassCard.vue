<script setup lang="ts">
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        as?: string | Component;
        level?: 'base' | 'raised' | 'inset';
        padding?: 'none' | 'sm' | 'md' | 'lg';
        interactive?: boolean;
    }>(),
    { as: 'div', level: 'base', padding: 'md', interactive: false },
);

const levelClass = {
    base: 'glass rounded-[var(--lg-radius-lg)]',
    raised: 'glass-raised rounded-[var(--lg-radius-lg)]',
    inset: 'glass-inset rounded-[var(--lg-radius)]',
};
const paddingClass = { none: '', sm: 'p-4', md: 'p-5 sm:p-6', lg: 'p-6 sm:p-8' };
</script>

<template>
    <component :is="as" :class="[levelClass[level], paddingClass[padding], interactive && 'glass-interactive']">
        <slot />
    </component>
</template>
