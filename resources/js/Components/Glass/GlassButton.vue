<script setup lang="ts">
import type { Component } from 'vue';

const props = withDefaults(
    defineProps<{
        as?: string | Component;
        variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
        size?: 'sm' | 'md';
        type?: 'button' | 'submit' | 'reset';
    }>(),
    { as: 'button', variant: 'secondary', size: 'md', type: 'button' },
);

const variantClass = {
    primary: 'bg-indigo-600 hover:bg-indigo-500 text-white border border-white/15 shadow-lg shadow-indigo-600/30',
    secondary: 'glass glass-interactive text-slate-200 hover:text-white',
    ghost: 'glass-hover text-slate-300 hover:text-white',
    danger: 'bg-rose-600 hover:bg-rose-500 text-white border border-white/15 shadow-lg shadow-rose-600/25',
};
const sizeClass = {
    sm: 'min-h-9 px-3 text-xs rounded-[var(--lg-radius-sm)]',
    md: 'min-h-11 px-4 text-sm rounded-[var(--lg-radius-sm)]',
};
</script>

<template>
    <component
        :is="as"
        :type="as === 'button' ? props.type : undefined"
        class="inline-flex items-center justify-center gap-2 font-semibold whitespace-nowrap transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
        :class="[variantClass[variant], sizeClass[size]]"
    >
        <slot />
    </component>
</template>
