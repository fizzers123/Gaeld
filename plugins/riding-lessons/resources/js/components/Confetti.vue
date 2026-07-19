<script setup>
const COLORS = ['#16a34a', '#f59e0b', '#3b82f6', '#ec4899', '#8b5cf6', '#ef4444'];

const pieces = Array.from({ length: 60 }, (_, i) => ({
    id: i,
    left: `${Math.random() * 100}%`,
    background: COLORS[i % COLORS.length],
    delay: `${Math.random() * 0.8}s`,
    duration: `${2 + Math.random() * 1.5}s`,
    rotate: `${Math.random() * 360}deg`,
}));
</script>

<template>
    <div class="pointer-events-none fixed inset-0 z-20 overflow-hidden" aria-hidden="true">
        <span
            v-for="piece in pieces"
            :key="piece.id"
            class="rl-confetti absolute -top-4 h-3 w-2 rounded-sm"
            :style="{
                left: piece.left,
                background: piece.background,
                animationDelay: piece.delay,
                animationDuration: piece.duration,
                transform: `rotate(${piece.rotate})`,
            }"
        />
    </div>
</template>
