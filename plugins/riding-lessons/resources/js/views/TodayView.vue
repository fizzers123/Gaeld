<script setup>
import { computed, onMounted, ref } from 'vue';
import { api, ApiError } from '../api.js';
import { formatMoney, formatTime } from '../format.js';
import AdjustSheet from '../components/AdjustSheet.vue';
import Confetti from '../components/Confetti.vue';
import LessonCard from '../components/LessonCard.vue';

const deck = ref([]); // lessons still awaiting a swipe
const reviewed = ref([]); // lessons decided this session (invoice actions live here)
const contacts = ref([]); // for the adjust sheet's customer picker
const streak = ref({ current: 0, longest: 0, reviewed_today: false });
const loading = ref(true);
const error = ref(null);
const busyInvoice = ref(null);
const flash = ref(null);
const adjusting = ref(false);
const celebrated = ref(false);
const cardRef = ref(null);

const topLesson = computed(() => deck.value[0] ?? null);
const done = computed(() => !loading.value && deck.value.length === 0);
const showConfetti = computed(() => done.value && celebrated.value);

async function load() {
    loading.value = true;
    error.value = null;
    try {
        const data = await api.get('/lessons/api/today');
        deck.value = data.lessons;
        streak.value = data.streak;
        // Customer picker for contact-less (e.g. Google-imported) lessons.
        if (data.lessons.some((l) => !l.contact)) {
            contacts.value = (await api.get('/lessons/api/contacts')).contacts;
        }
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

function showFlash(message) {
    flash.value = message;
    setTimeout(() => (flash.value = null), 2200);
}

/**
 * Sends the review decision for the top card. The card has already animated
 * off-screen; on failure it comes back into the deck.
 */
async function decide(action, { noShow = false, price = null, contactId = null } = {}) {
    const lesson = topLesson.value;
    if (!lesson) return;

    adjusting.value = false;
    deck.value = deck.value.slice(1);

    try {
        const patch = {};
        if (price !== null && String(price) !== String(lesson.price)) patch.price = price;
        if (contactId !== null && contactId !== lesson.contact?.id) patch.contact_id = contactId;
        if (Object.keys(patch).length) {
            await api.patch(`/lessons/api/lessons/${lesson.uuid}`, patch);
        }

        const path = action === 'confirm' ? 'confirm' : 'cancel';
        const body = action === 'confirm' ? {} : { no_show: noShow };
        const data = await api.post(`/lessons/api/lessons/${lesson.uuid}/${path}`, body);

        reviewed.value.unshift(data.lesson);
        // Optimistic: the exact value is refetched when the deck empties.
        streak.value = {
            ...streak.value,
            reviewed_today: true,
            current: Math.max(streak.value.current, 1),
        };

        if (deck.value.length === 0) {
            celebrated.value = true;
            // Pull the fresh streak for the done screen.
            const today = await api.get('/lessons/api/today');
            streak.value = today.streak;
        }
    } catch (e) {
        deck.value = [lesson, ...deck.value];
        error.value = e.message;
    }
}

function onSwiped(direction) {
    decide(direction === 'confirm' ? 'confirm' : 'cancel');
}

// Fallback buttons drive the same fly-out animation as a swipe.
function buttonDecide(direction) {
    cardRef.value?.fly(direction);
}

async function sendInvoice(lesson) {
    busyInvoice.value = lesson.uuid;
    error.value = null;
    try {
        const data = await api.post(`/lessons/api/lessons/${lesson.uuid}/finalize-invoice`, { send: true });
        const index = reviewed.value.findIndex((l) => l.uuid === lesson.uuid);
        if (index !== -1) reviewed.value[index] = data.lesson;
        showFlash('Rechnig isch unterwägs! 📬');
    } catch (e) {
        if (e instanceof ApiError && e.status === 409) {
            showFlash('Rechnig wird grad erstellt — probier grad nomal. ⏳');
        } else {
            error.value = e.message;
        }
    } finally {
        busyInvoice.value = null;
    }
}

const statusLabels = {
    confirmed: 'Bestätigt ✅',
    cancelled: 'Abgsait ✖️',
    no_show: 'No-Show 🙈',
};

const invoiceLabels = {
    draft: 'Entwurf',
    sent: 'Verschickt',
    paid: 'Bezahlt 💚',
    overdue: 'Überfällig',
    cancelled: 'Storniert',
};

onMounted(load);
</script>

<template>
    <div class="space-y-4 pt-2">
        <Confetti v-if="showConfetti" />

        <div
            v-if="flash"
            class="fixed inset-x-4 top-4 z-10 mx-auto max-w-md rounded-xl bg-green-800 px-4 py-3 text-center text-sm font-medium text-white shadow-lg"
        >
            {{ flash }}
        </div>

        <!-- Streak -->
        <div class="flex items-center justify-between rounded-2xl bg-green-800 px-4 py-3 text-white">
            <p class="text-sm font-medium">
                🔥 {{ streak.current }} {{ streak.current === 1 ? 'Tag' : 'Täg' }} am Stück
            </p>
            <p class="text-xs text-green-200">Rekord: {{ streak.longest }}</p>
        </div>

        <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ error }}</p>

        <p v-if="loading" class="py-12 text-center text-stone-400">Lade…</p>

        <!-- Swipe deck -->
        <template v-else-if="topLesson">
            <p class="text-center text-sm text-stone-500">
                No {{ deck.length }} zum Beurteile — wisch rächts zum Bestätige, links zum Absäge.
            </p>

            <div class="relative min-h-[22rem]">
                <!-- Peek of the next card -->
                <div
                    v-if="deck[1]"
                    class="absolute inset-x-3 top-2 h-full scale-[0.97] rounded-3xl border border-stone-200 bg-white opacity-60 shadow"
                />
                <LessonCard
                    ref="cardRef"
                    :key="topLesson.uuid"
                    :lesson="topLesson"
                    class="relative z-10"
                    @swiped="onSwiped"
                    @longpress="adjusting = true"
                />
            </div>

            <div class="grid grid-cols-3 gap-2">
                <button
                    type="button"
                    class="rounded-xl bg-stone-200 py-3 text-sm font-semibold text-stone-700 active:bg-stone-300"
                    @click="buttonDecide('cancel')"
                >
                    ✕ Absäge
                </button>
                <button
                    type="button"
                    class="rounded-xl bg-stone-100 py-3 text-sm font-semibold text-stone-500 active:bg-stone-200"
                    @click="adjusting = true"
                >
                    ⚙️ Aapasse
                </button>
                <button
                    type="button"
                    class="rounded-xl bg-green-700 py-3 text-sm font-semibold text-white active:bg-green-800"
                    @click="buttonDecide('confirm')"
                >
                    ✓ Bestätige
                </button>
            </div>
            <p class="text-center text-xs text-stone-400">Lang drucke zum Priis aapasse</p>
        </template>

        <!-- Done screen -->
        <div v-else class="py-12 text-center">
            <p class="text-5xl">🎉</p>
            <p class="mt-3 text-xl font-bold">Alles erledigt!</p>
            <p v-if="streak.current > 0" class="mt-1 text-stone-500">
                🔥 {{ streak.current }} {{ streak.current === 1 ? 'Tag' : 'Täg' }} am Stück — wiiter so!
            </p>
            <p v-else class="mt-1 text-stone-500">Kei Lektione zum Beurteile.</p>
        </div>

        <!-- Reviewed this session: invoice follow-ups -->
        <template v-if="reviewed.length">
            <h2 class="pt-2 text-sm font-semibold text-stone-500">Grad erledigt</h2>
            <article
                v-for="lesson in reviewed"
                :key="lesson.uuid"
                class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm"
            >
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <p class="font-semibold">{{ lesson.title }}</p>
                        <p class="text-sm text-stone-500">
                            {{ lesson.contact?.name ?? 'Ohni Kund:in' }} · {{ formatTime(lesson.starts_at) }}
                        </p>
                        <p class="text-sm font-medium text-stone-600">
                            {{ statusLabels[lesson.status] ?? lesson.status }}
                            <template v-if="lesson.invoice">
                                · Rechnig {{ lesson.invoice.number }}
                                ({{ invoiceLabels[lesson.invoice.status] ?? lesson.invoice.status }})
                            </template>
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-2">
                        <p class="font-semibold">{{ formatMoney(lesson.price, lesson.currency) }}</p>
                        <button
                            v-if="lesson.status === 'confirmed' && (!lesson.invoice || lesson.invoice.status === 'draft')"
                            type="button"
                            class="rounded-xl bg-green-700 px-3 py-2 text-xs font-semibold text-white active:bg-green-800 disabled:opacity-50"
                            :disabled="busyInvoice === lesson.uuid"
                            @click="sendInvoice(lesson)"
                        >
                            Rechnig schicke 📬
                        </button>
                    </div>
                </div>
            </article>
        </template>

        <AdjustSheet
            v-if="adjusting && topLesson"
            :lesson="topLesson"
            :contacts="contacts"
            @close="adjusting = false"
            @confirm="({ price, contactId }) => decide('confirm', { price, contactId })"
            @cancel="decide('cancel')"
            @no-show="decide('cancel', { noShow: true })"
        />
    </div>
</template>
