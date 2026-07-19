<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api.js';
import { formatDate, formatMoney, formatTime } from '../format.js';
import LessonForm from '../components/LessonForm.vue';
import LessonTypeManager from '../components/LessonTypeManager.vue';

const lessons = ref([]);
const contacts = ref([]);
const lessonTypes = ref([]);
const loading = ref(true);
const error = ref(null);
const showForm = ref(false);
const showTypes = ref(false);
const editing = ref(null); // lesson being edited, or null for the create form

async function load() {
    loading.value = true;
    error.value = null;
    try {
        const from = new Date();
        from.setHours(0, 0, 0, 0);
        const to = new Date(from);
        to.setDate(to.getDate() + 60);

        const [lessonData, contactData, typeData] = await Promise.all([
            api.get(`/lessons/api/lessons?from=${from.toISOString()}&to=${to.toISOString()}`),
            api.get('/lessons/api/contacts'),
            api.get('/lessons/api/lesson-types'),
        ]);
        lessons.value = lessonData.lessons;
        contacts.value = contactData.contacts;
        lessonTypes.value = typeData.lesson_types;
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

const upcoming = computed(() =>
    lessons.value.filter((l) => l.status === 'planned' || l.status === 'awaiting_review'),
);

function sortLessons() {
    lessons.value.sort((a, b) => a.starts_at.localeCompare(b.starts_at));
}

function toggleCreate() {
    editing.value = null;
    showForm.value = !showForm.value;
}

function edit(lesson) {
    editing.value = lesson;
    showForm.value = true;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function onCreated(lesson) {
    lessons.value.push(lesson);
    sortLessons();
    showForm.value = false;
}

function onUpdated(lesson) {
    const index = lessons.value.findIndex((l) => l.uuid === lesson.uuid);
    if (index !== -1) lessons.value[index] = lesson;
    sortLessons();
    showForm.value = false;
    editing.value = null;
}

function onContactCreated(contact) {
    contacts.value.push(contact);
    contacts.value.sort((a, b) => a.name.localeCompare(b.name));
}

function onTypeCreated(type) {
    lessonTypes.value.push(type);
}

async function remove(lesson) {
    if (!window.confirm(`Lektion "${lesson.title}" würkli lösche?`)) return;
    error.value = null;
    try {
        await api.delete(`/lessons/api/lessons/${lesson.uuid}`);
        lessons.value = lessons.value.filter((l) => l.uuid !== lesson.uuid);
    } catch (e) {
        error.value = e.message;
    }
}

onMounted(load);
</script>

<template>
    <div class="space-y-3 pt-2">
        <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ error }}</p>

        <div class="flex gap-2">
            <button
                type="button"
                class="flex-1 rounded-xl bg-green-700 py-2.5 text-sm font-semibold text-white active:bg-green-800"
                @click="toggleCreate"
            >
                {{ showForm ? 'Abbräche' : '+ Neui Lektion' }}
            </button>
            <button
                type="button"
                class="rounded-xl bg-stone-200 px-4 py-2.5 text-sm font-semibold text-stone-700 active:bg-stone-300"
                @click="showTypes = !showTypes"
            >
                Lektionstype
            </button>
        </div>

        <LessonForm
            v-if="showForm"
            :contacts="contacts"
            :lesson-types="lessonTypes"
            :lesson="editing"
            @created="onCreated"
            @updated="onUpdated"
            @contact-created="onContactCreated"
            @type-created="onTypeCreated"
        />

        <LessonTypeManager
            v-if="showTypes"
            :lesson-types="lessonTypes"
            @changed="load"
        />

        <p v-if="loading" class="py-12 text-center text-stone-400">Lade…</p>

        <div v-else-if="upcoming.length === 0" class="py-16 text-center">
            <p class="text-4xl">🌿</p>
            <p class="mt-2 font-semibold">Nüt planed.</p>
            <p class="text-sm text-stone-500">Leg mit „Neui Lektion" los.</p>
        </div>

        <article
            v-for="lesson in upcoming"
            :key="lesson.uuid"
            class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm"
            :class="{ 'ring-2 ring-green-600': editing?.uuid === lesson.uuid }"
        >
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="font-semibold">{{ lesson.title }}</h2>
                    <p class="text-sm text-stone-500">{{ lesson.contact?.name ?? 'Ohni Kund:in' }}</p>
                    <p class="text-sm text-stone-500">
                        {{ formatDate(lesson.starts_at) }} · {{ formatTime(lesson.starts_at) }}–{{ formatTime(lesson.ends_at) }}
                        <template v-if="lesson.location"> · {{ lesson.location }}</template>
                    </p>
                </div>
                <p class="shrink-0 font-semibold">{{ formatMoney(lesson.price, lesson.currency) }}</p>
            </div>
            <div class="mt-3 flex gap-2">
                <button
                    type="button"
                    class="flex-1 rounded-xl bg-stone-100 py-2 text-sm font-semibold text-stone-700 active:bg-stone-200"
                    @click="edit(lesson)"
                >
                    ✏️ Bearbeite
                </button>
                <button
                    type="button"
                    class="rounded-xl bg-stone-100 px-4 py-2 text-sm font-semibold text-stone-400 active:bg-stone-200"
                    @click="remove(lesson)"
                >
                    Lösche
                </button>
            </div>
        </article>
    </div>
</template>
