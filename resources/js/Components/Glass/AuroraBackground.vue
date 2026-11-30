<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { startShaderBackground } from './shaderBackground';

const canvas = ref<HTMLCanvasElement | null>(null);
const shaderRunning = ref(false);
let stop: (() => void) | null = null;

onMounted(() => {
    if (!canvas.value) return;
    // Reduced motion: draw one still frame instead of animating
    const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    stop = startShaderBackground(canvas.value, animate);
    shaderRunning.value = stop !== null;
});
onUnmounted(() => stop?.());
</script>

<template>
    <!-- Ambient background behind glass surfaces; CSS blobs are the fallback when WebGL2 is unavailable -->
    <div class="lg-aurora" aria-hidden="true">
        <canvas ref="canvas" v-show="shaderRunning"></canvas>
        <template v-if="!shaderRunning"><span></span><span></span><span></span></template>
    </div>
</template>
