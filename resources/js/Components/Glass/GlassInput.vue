<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ label?: string; error?: string }>();
const model = defineModel<string | number>();
const id = useId();
</script>

<template>
    <div class="space-y-1.5">
        <label v-if="label" :for="id" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider">{{ label }}</label>
        <div class="relative">
            <span v-if="$slots.icon" class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400" aria-hidden="true">
                <slot name="icon" />
            </span>
            <input
                :id="id"
                v-model="model"
                v-bind="$attrs"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? `${id}-error` : undefined"
                class="glass-input w-full min-h-11 pr-4 rounded-[var(--lg-radius-sm)] text-sm placeholder-slate-500"
                :class="$slots.icon ? 'pl-10' : 'pl-4'"
            />
        </div>
        <p v-if="error" :id="`${id}-error`" class="text-xs text-rose-400">{{ error }}</p>
    </div>
</template>
