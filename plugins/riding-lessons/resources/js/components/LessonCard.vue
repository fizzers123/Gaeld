<script setup>
import { computed, ref } from 'vue';
import { formatDate, formatMoney, formatTime } from '../format.js';

const props = defineProps({
    lesson: { type: Object, required: true },
    // Only the top card of the stack reacts to pointer input.
    interactive: { type: Boolean, default: true },
});

const emit = defineEmits(['swiped', 'longpress']);

const SWIPE_THRESHOLD = 110;
const LONGPRESS_MS = 550;

const dx = ref(0);
const dy = ref(0);
const dragging = ref(false);
const leaving = ref(null); // 'confirm' | 'cancel' while animating off-screen

let startX = 0;
let startY = 0;
let longpressTimer = null;

function clearLongpress() {
    if (longpressTimer) {
        clearTimeout(longpressTimer);
        longpressTimer = null;
    }
}

function onPointerDown(event) {
    if (!props.interactive || leaving.value) return;
    dragging.value = true;
    startX = event.clientX;
    startY = event.clientY;
    event.currentTarget.setPointerCapture(event.pointerId);
    longpressTimer = setTimeout(() => {
        dragging.value = false;
        dx.value = 0;
        dy.value = 0;
        emit('longpress');
    }, LONGPRESS_MS);
}

function onPointerMove(event) {
    if (!dragging.value) return;
    dx.value = event.clientX - startX;
    dy.value = event.clientY - startY;
    if (Math.abs(dx.value) > 10 || Math.abs(dy.value) > 10) clearLongpress();
}

function onPointerUp() {
    clearLongpress();
    if (!dragging.value) return;
    dragging.value = false;

    if (dx.value > SWIPE_THRESHOLD) {
        fly('confirm');
    } else if (dx.value < -SWIPE_THRESHOLD) {
        fly('cancel');
    } else {
        dx.value = 0;
        dy.value = 0;
    }
}

function fly(direction) {
    leaving.value = direction;
    dx.value = direction === 'confirm' ? window.innerWidth : -window.innerWidth;
    setTimeout(() => emit('swiped', direction), 220);
}

// Exposed so the fallback buttons can trigger the same animation.
defineExpose({ fly });

const style = computed(() => ({
    transform: `translate(${dx.value}px, ${dy.value * 0.2}px) rotate(${dx.value * 0.04}deg)`,
    transition: dragging.value ? 'none' : 'transform 0.22s ease',
}));

const confirmOpacity = computed(() => Math.min(Math.max(dx.value, 0) / SWIPE_THRESHOLD, 1));
const cancelOpacity = computed(() => Math.min(Math.max(-dx.value, 0) / SWIPE_THRESHOLD, 1));
</script>

<template>
    <div
        class="relative touch-pan-y select-none rounded-3xl border border-stone-200 bg-white p-5 shadow-lg"
        :style="style"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="onPointerUp"
        @pointercancel="onPointerUp"
    >
        <span
            class="absolute left-4 top-4 -rotate-12 rounded-lg border-4 border-green-600 px-2 py-1 text-lg font-black text-green-600"
            :style="{ opacity: confirmOpacity }"
        >
            SUPER ✓
        </span>
        <span
            class="absolute right-4 top-4 rotate-12 rounded-lg border-4 border-red-500 px-2 py-1 text-lg font-black text-red-500"
            :style="{ opacity: cancelOpacity }"
        >
            ABGSAIT ✕
        </span>

        <div class="pt-6 text-center">
            <p class="text-5xl">🐴</p>
            <h2 class="mt-3 text-xl font-bold">{{ lesson.title }}</h2>
            <p class="mt-1 text-stone-500">{{ lesson.contact?.name ?? 'Ohni Kund:in' }}</p>
            <p class="mt-3 text-sm text-stone-500">
                {{ formatDate(lesson.starts_at) }} · {{ formatTime(lesson.starts_at) }}–{{ formatTime(lesson.ends_at) }}
            </p>
            <p v-if="lesson.location" class="text-sm text-stone-500">📍 {{ lesson.location }}</p>
            <p class="mt-3 text-2xl font-bold text-green-800">{{ formatMoney(lesson.price, lesson.currency) }}</p>
            <p v-if="lesson.notes" class="mt-2 line-clamp-2 text-sm text-stone-400">{{ lesson.notes }}</p>
        </div>
    </div>
</template>
