<script setup lang="ts">
import { nextTick, onUnmounted, ref, useId, watch } from 'vue';

// placement="center" is a modal; placement="right" is the slide-in side panel
const props = withDefaults(
    defineProps<{ open: boolean; title?: string; placement?: 'center' | 'right'; size?: 'md' | 'lg' | 'xl' }>(),
    { placement: 'center', size: 'lg' },
);
const emit = defineEmits<{ close: [] }>();
const titleId = useId();
const panel = ref<HTMLElement | null>(null);
let restoreFocus: HTMLElement | null = null;

const sizeClass = { md: 'max-w-md', lg: 'max-w-2xl', xl: 'max-w-4xl' };
const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])';

const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') return emit('close');
    if (e.key !== 'Tab' || !panel.value) return;
    // Keep Tab inside the dialog
    const focusables = panel.value.querySelectorAll<HTMLElement>(focusableSelector);
    if (!focusables.length) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
    }
};

const release = () => {
    window.removeEventListener('keydown', onKey);
    document.body.style.overflow = '';
    restoreFocus?.focus();
    restoreFocus = null;
};

watch(
    () => props.open,
    async (open) => {
        if (!open) return release();
        restoreFocus = document.activeElement as HTMLElement | null;
        window.addEventListener('keydown', onKey);
        document.body.style.overflow = 'hidden';
        await nextTick();
        panel.value?.focus();
    },
    { immediate: true },
);
onUnmounted(release);
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
            enter-active-class="transition-opacity duration-200"
            leave-active-class="transition-opacity duration-150"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex glass-scrim"
                :class="placement === 'right' ? 'justify-end' : 'items-end sm:items-center justify-center sm:p-4'"
                @click.self="emit('close')"
            >
                <div
                    ref="panel"
                    role="dialog"
                    aria-modal="true"
                    :aria-labelledby="title || $slots.header ? titleId : undefined"
                    tabindex="-1"
                    class="glass-overlay w-full flex flex-col outline-none text-slate-100"
                    :class="[
                        sizeClass[size],
                        placement === 'right'
                            ? 'h-full rounded-none sm:rounded-l-[var(--lg-radius-lg)]'
                            : 'max-h-[90vh] rounded-t-[var(--lg-radius-lg)] sm:rounded-[var(--lg-radius-lg)]',
                    ]"
                >
                    <div v-if="title || $slots.header" class="p-5 sm:p-6 border-b border-[var(--lg-border)] flex items-start justify-between gap-4">
                        <div :id="titleId" class="min-w-0">
                            <slot name="header">
                                <h2 class="text-lg font-bold text-white">{{ title }}</h2>
                            </slot>
                        </div>
                        <slot name="close" />
                    </div>
                    <div class="flex-1 overflow-y-auto p-5 sm:p-6">
                        <slot />
                    </div>
                    <div v-if="$slots.footer" class="p-4 sm:p-5 border-t border-[var(--lg-border)] flex flex-wrap justify-end gap-2">
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
