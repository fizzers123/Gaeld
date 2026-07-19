<script setup>
import { inject, onMounted, ref } from 'vue';
import TodayView from './views/TodayView.vue';
import PlanView from './views/PlanView.vue';
import CalendarView from './views/CalendarView.vue';
import { getPushState, subscribeToPush, unsubscribeFromPush } from './push.js';

const bootstrap = inject('bootstrap', {});
const tab = ref('today');

// 'hidden' until we know push is supported AND the server has VAPID keys.
const pushState = ref('hidden');
const pushBusy = ref(false);

onMounted(async () => {
    if (!bootstrap.vapidPublicKey) return;
    pushState.value = await getPushState();
});

async function togglePush() {
    if (pushBusy.value) return;
    pushBusy.value = true;
    try {
        pushState.value = pushState.value === 'subscribed'
            ? await unsubscribeFromPush()
            : await subscribeToPush(bootstrap.vapidPublicKey);
    } catch {
        // leave state as-is; user can retry
    } finally {
        pushBusy.value = false;
    }
}
</script>

<template>
    <div class="mx-auto flex min-h-dvh max-w-lg flex-col bg-stone-50 text-stone-900">
        <header class="flex items-center justify-between px-4 pt-[calc(env(safe-area-inset-top)+1rem)] pb-3">
            <div>
                <h1 class="text-xl font-bold">Reitstunde 🐴</h1>
                <p class="text-sm text-stone-500">Hoi {{ bootstrap.userName }}!</p>
            </div>
            <div class="flex items-center gap-2">
                <button
                    v-if="pushState === 'subscribed' || pushState === 'unsubscribed'"
                    type="button"
                    class="rounded-xl px-3 py-2 text-lg"
                    :class="pushState === 'subscribed' ? 'bg-green-100' : 'bg-stone-200 grayscale'"
                    :title="pushState === 'subscribed' ? 'Erinnerig us' : 'Tägliche Erinnerig aa'"
                    :disabled="pushBusy"
                    @click="togglePush"
                >
                    🔔
                </button>
                <a
                    href="/"
                    class="rounded-xl bg-stone-200 px-3 py-2 text-sm font-semibold text-stone-700 active:bg-stone-300"
                >
                    ← Gäld
                </a>
            </div>
        </header>

        <main class="flex-1 overflow-y-auto px-4 pb-24">
            <TodayView v-if="tab === 'today'" />
            <PlanView v-else-if="tab === 'plan'" />
            <CalendarView v-else />
        </main>

        <nav class="fixed inset-x-0 bottom-0 mx-auto flex max-w-lg border-t border-stone-200 bg-white pb-[env(safe-area-inset-bottom)]">
            <button
                type="button"
                class="flex-1 py-3 text-center text-sm font-semibold"
                :class="tab === 'today' ? 'text-green-800' : 'text-stone-400'"
                @click="tab = 'today'"
            >
                ✅ Hüt
            </button>
            <button
                type="button"
                class="flex-1 py-3 text-center text-sm font-semibold"
                :class="tab === 'plan' ? 'text-green-800' : 'text-stone-400'"
                @click="tab = 'plan'"
            >
                🗓️ Plane
            </button>
            <button
                type="button"
                class="flex-1 py-3 text-center text-sm font-semibold"
                :class="tab === 'calendar' ? 'text-green-800' : 'text-stone-400'"
                @click="tab = 'calendar'"
            >
                📅 Kaländer
            </button>
        </nav>
    </div>
</template>
