<script setup lang="ts">
import { computed } from 'vue';

// Tiny 0-100 trend line; values oldest first
const props = withDefaults(defineProps<{ values: number[]; width?: number; height?: number }>(), { width: 80, height: 24 });

const points = computed(() => {
    if (props.values.length < 2) return '';
    const step = props.width / (props.values.length - 1);
    return props.values
        .map((v, i) => `${(i * step).toFixed(1)},${(props.height - (Math.max(0, Math.min(100, v)) / 100) * props.height).toFixed(1)}`)
        .join(' ');
});
const rising = computed(() => props.values.length > 1 && props.values[props.values.length - 1] >= props.values[0]);
</script>

<template>
    <svg v-if="points" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="values.join(', ')" class="overflow-visible">
        <polyline :points="points" fill="none" :class="rising ? 'stroke-emerald-400' : 'stroke-rose-400'" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" />
    </svg>
    <span v-else class="text-[10px] text-slate-600">—</span>
</template>
