<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api.js';
import { formatMoney, formatTime } from '../format.js';

const monthStart = ref(startOfMonth(new Date()));
const lessons = ref([]);
const selectedDay = ref(dateKey(new Date()));
const loading = ref(false);
const error = ref(null);
const google = ref(null); // /google/status payload
const googleBusy = ref(false);

function startOfMonth(d) {
    return new Date(d.getFullYear(), d.getMonth(), 1);
}

function dateKey(d) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

const monthLabel = computed(() =>
    new Intl.DateTimeFormat('de-CH', { month: 'long', year: 'numeric' }).format(monthStart.value),
);

// Monday-first grid covering the whole month.
const gridDays = computed(() => {
    const first = new Date(monthStart.value);
    const gridStart = new Date(first);
    gridStart.setDate(first.getDate() - ((first.getDay() + 6) % 7));

    const days = [];
    const day = new Date(gridStart);
    while (days.length < 42) {
        days.push({
            key: dateKey(day),
            date: day.getDate(),
            inMonth: day.getMonth() === monthStart.value.getMonth(),
            isToday: dateKey(day) === dateKey(new Date()),
        });
        day.setDate(day.getDate() + 1);
        if (days.length % 7 === 0 && day > new Date(monthStart.value.getFullYear(), monthStart.value.getMonth() + 1, 0)) {
            break;
        }
    }
    return days;
});

const lessonsByDay = computed(() => {
    const map = {};
    for (const lesson of lessons.value) {
        const key = dateKey(new Date(lesson.starts_at));
        (map[key] ??= []).push(lesson);
    }
    return map;
});

const selectedLessons = computed(() => lessonsByDay.value[selectedDay.value] ?? []);

const statusDot = {
    planned: 'bg-blue-400',
    awaiting_review: 'bg-amber-400',
    confirmed: 'bg-green-500',
    cancelled: 'bg-stone-300',
    no_show: 'bg-red-400',
};

const statusChip = {
    planned: ['Planed', 'bg-blue-100 text-blue-800'],
    awaiting_review: ['Z beurteile', 'bg-amber-100 text-amber-800'],
    confirmed: ['Bestätigt', 'bg-green-100 text-green-800'],
    cancelled: ['Abgsait', 'bg-stone-100 text-stone-500'],
    no_show: ['No-Show', 'bg-red-100 text-red-700'],
};

async function load() {
    loading.value = true;
    error.value = null;
    try {
        const from = new Date(monthStart.value.getFullYear(), monthStart.value.getMonth(), 1);
        from.setDate(from.getDate() - 7); // grid overflow days
        const to = new Date(monthStart.value.getFullYear(), monthStart.value.getMonth() + 1, 1);
        to.setDate(to.getDate() + 7);

        const data = await api.get(`/lessons/api/lessons?from=${from.toISOString()}&to=${to.toISOString()}`);
        lessons.value = data.lessons;
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

function shiftMonth(delta) {
    monthStart.value = new Date(monthStart.value.getFullYear(), monthStart.value.getMonth() + delta, 1);
    load();
}

// ── Google connection ───────────────────────────────────────
async function loadGoogle() {
    try {
        google.value = await api.get('/lessons/api/google/status');
    } catch {
        google.value = null;
    }
}

async function disconnectGoogle() {
    if (!window.confirm('Google Kaländer würkli trenne?')) return;
    googleBusy.value = true;
    try {
        await api.post('/lessons/api/google/disconnect');
        await loadGoogle();
    } finally {
        googleBusy.value = false;
    }
}

const googleFlash = ref(null);

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const googleResult = params.get('google');
    if (googleResult) {
        googleFlash.value = {
            connected: 'Google Kaländer verbunde! 🎉',
            denied: 'Verbindig abbroche.',
            error: 'Da isch öppis schiefgloffe — probier nomal.',
        }[googleResult] ?? null;
        window.history.replaceState({}, '', '/lessons/app');
    }

    load();
    loadGoogle();
});
</script>

<template>
    <div class="space-y-3 pt-2">
        <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ error }}</p>
        <p v-if="googleFlash" class="rounded-xl bg-green-50 px-4 py-3 text-sm text-green-800">{{ googleFlash }}</p>

        <!-- Month navigation -->
        <div class="flex items-center justify-between">
            <button type="button" class="rounded-xl bg-stone-200 px-4 py-2 font-semibold active:bg-stone-300" @click="shiftMonth(-1)">‹</button>
            <h2 class="font-semibold capitalize">{{ monthLabel }}</h2>
            <button type="button" class="rounded-xl bg-stone-200 px-4 py-2 font-semibold active:bg-stone-300" @click="shiftMonth(1)">›</button>
        </div>

        <!-- Month grid -->
        <div class="rounded-2xl border border-stone-200 bg-white p-2 shadow-sm">
            <div class="grid grid-cols-7 text-center text-xs font-medium text-stone-400">
                <span v-for="d in ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So']" :key="d" class="py-1">{{ d }}</span>
            </div>
            <div class="grid grid-cols-7">
                <button
                    v-for="day in gridDays"
                    :key="day.key"
                    type="button"
                    class="flex aspect-square flex-col items-center justify-center gap-0.5 rounded-lg text-sm"
                    :class="[
                        day.inMonth ? 'text-stone-800' : 'text-stone-300',
                        selectedDay === day.key ? 'bg-green-100 font-bold' : 'active:bg-stone-100',
                        day.isToday && selectedDay !== day.key ? 'font-bold text-green-800' : '',
                    ]"
                    @click="selectedDay = day.key"
                >
                    <span>{{ day.date }}</span>
                    <span class="flex h-1.5 gap-0.5">
                        <span
                            v-for="lesson in (lessonsByDay[day.key] ?? []).slice(0, 3)"
                            :key="lesson.uuid"
                            class="h-1.5 w-1.5 rounded-full"
                            :class="statusDot[lesson.status] ?? 'bg-stone-300'"
                        />
                    </span>
                </button>
            </div>
        </div>

        <p v-if="loading" class="text-center text-sm text-stone-400">Lade…</p>

        <!-- Selected day -->
        <div v-if="selectedLessons.length === 0 && !loading" class="py-6 text-center text-sm text-stone-400">
            Kei Lektione a däm Tag.
        </div>
        <article
            v-for="lesson in selectedLessons"
            :key="lesson.uuid"
            class="flex items-center justify-between gap-2 rounded-2xl border border-stone-200 bg-white p-3 shadow-sm"
        >
            <div>
                <p class="font-semibold">
                    {{ formatTime(lesson.starts_at) }}–{{ formatTime(lesson.ends_at) }} · {{ lesson.title }}
                </p>
                <p class="text-sm text-stone-500">
                    {{ lesson.contact?.name ?? 'Ohni Kund:in' }}
                    <template v-if="lesson.location"> · {{ lesson.location }}</template>
                </p>
            </div>
            <div class="flex shrink-0 flex-col items-end gap-1">
                <span
                    class="rounded-full px-2 py-0.5 text-xs font-semibold"
                    :class="(statusChip[lesson.status] ?? ['?', 'bg-stone-100'])[1]"
                >
                    {{ (statusChip[lesson.status] ?? [lesson.status])[0] }}
                </span>
                <span class="text-sm font-semibold">{{ formatMoney(lesson.price, lesson.currency) }}</span>
            </div>
        </article>

        <!-- Google Calendar connection -->
        <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
            <h2 class="text-sm font-semibold">Google Kaländer</h2>
            <template v-if="google && !google.configured">
                <p class="mt-1 text-sm text-stone-500">
                    No nid konfiguriert — Google Client-ID und -Secret im .env setze
                    (RIDING_LESSONS_GOOGLE_CLIENT_ID / _SECRET).
                </p>
            </template>
            <template v-else-if="google && google.connected">
                <p class="mt-1 text-sm text-stone-500">
                    Verbunde als {{ google.google_email ?? '–' }} · Kaländer «Reitstunde»
                    wird alli 15 Minute abgliche.
                </p>
                <button
                    type="button"
                    class="mt-2 text-sm text-red-600 underline"
                    :disabled="googleBusy"
                    @click="disconnectGoogle"
                >
                    Trenne
                </button>
            </template>
            <template v-else-if="google">
                <p class="mt-1 text-sm text-stone-500">
                    Lektione automatisch mit dim Google Kaländer abgliche — Termin wo du
                    dert iträisch, tauched hie uf.
                </p>
                <a
                    href="/lessons/google/connect"
                    class="mt-2 inline-block rounded-xl bg-green-700 px-4 py-2 text-sm font-semibold text-white active:bg-green-800"
                >
                    Mit Google verbinde
                </a>
            </template>
        </div>
    </div>
</template>
