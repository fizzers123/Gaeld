<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { api, ApiError } from '../api.js';

const props = defineProps({
    contacts: { type: Array, required: true },
    lessonTypes: { type: Array, required: true },
    // When set, the form edits this lesson instead of creating a new one.
    lesson: { type: Object, default: null },
});

const emit = defineEmits(['created', 'updated', 'contact-created', 'type-created']);

// datetime-local wants "YYYY-MM-DDTHH:mm" in the browser's timezone.
function toLocalInput(iso) {
    const d = new Date(iso);
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function initialForm() {
    if (props.lesson) {
        return {
            contact_id: props.lesson.contact?.id ?? '',
            lesson_type_uuid: props.lesson.lesson_type?.uuid ?? '',
            title: props.lesson.raw_title ?? '',
            starts_at: toLocalInput(props.lesson.starts_at),
            location: props.lesson.location ?? '',
            price: props.lesson.price ?? '',
            notes: props.lesson.notes ?? '',
        };
    }
    return { contact_id: '', lesson_type_uuid: '', title: '', starts_at: '', location: '', price: '', notes: '' };
}

const form = ref(initialForm());
const saving = ref(false);
const error = ref(null);
const fieldErrors = ref({});

const isEdit = computed(() => props.lesson !== null);

// Guards the price autofill when the whole form is re-seeded from a lesson.
let seedingForm = false;

watch(() => props.lesson, async () => {
    seedingForm = true;
    form.value = initialForm();
    error.value = null;
    fieldErrors.value = {};
    await nextTick();
    seedingForm = false;
});

// Selecting a type pre-fills the price; the user can still override it.
watch(
    () => form.value.lesson_type_uuid,
    (uuid) => {
        if (seedingForm) return;
        const type = props.lessonTypes.find((t) => t.uuid === uuid);
        if (type) form.value.price = type.price;
    },
);

// Duration for the computed ends_at: selected type > original lesson span > 60 min.
function durationMinutes() {
    const type = props.lessonTypes.find((t) => t.uuid === form.value.lesson_type_uuid);
    if (type) return type.duration_minutes;
    if (props.lesson) {
        return Math.round((new Date(props.lesson.ends_at) - new Date(props.lesson.starts_at)) / 60000);
    }
    return 60;
}

async function submit() {
    saving.value = true;
    error.value = null;
    fieldErrors.value = {};
    try {
        // datetime-local has no zone; the browser runs in the stable's
        // timezone, so this converts to the intended instant.
        const startsAt = new Date(form.value.starts_at);
        const endsAt = new Date(startsAt.getTime() + durationMinutes() * 60000);
        const payload = {
            contact_id: form.value.contact_id || null,
            lesson_type_uuid: form.value.lesson_type_uuid || null,
            title: form.value.title || null,
            starts_at: startsAt.toISOString(),
            ends_at: endsAt.toISOString(),
            location: form.value.location || null,
            price: form.value.price === '' ? null : form.value.price,
            notes: form.value.notes || null,
        };

        if (isEdit.value) {
            const data = await api.patch(`/lessons/api/lessons/${props.lesson.uuid}`, payload);
            emit('updated', data.lesson);
        } else {
            const data = await api.post('/lessons/api/lessons', payload);
            emit('created', data.lesson);
            form.value = initialForm();
        }
    } catch (e) {
        error.value = e.message;
        if (e instanceof ApiError && e.errors) fieldErrors.value = e.errors;
    } finally {
        saving.value = false;
    }
}

// ── Inline quick-add: customer ──────────────────────────────
const addingContact = ref(false);
const newContact = ref({ name: '', phone: '' });
const contactError = ref(null);

async function addContact() {
    contactError.value = null;
    try {
        const data = await api.post('/lessons/api/contacts', {
            name: newContact.value.name,
            phone: newContact.value.phone,
        });
        emit('contact-created', data.contact);
        form.value.contact_id = data.contact.id;
        newContact.value = { name: '', phone: '' };
        addingContact.value = false;
    } catch (e) {
        contactError.value = e.message;
    }
}

// ── Inline quick-add: lesson type ───────────────────────────
const addingType = ref(false);
const newType = ref({ name: '', duration_minutes: 60, price: '' });
const typeError = ref(null);

async function addType() {
    typeError.value = null;
    try {
        const data = await api.post('/lessons/api/lesson-types', {
            name: newType.value.name,
            duration_minutes: Number(newType.value.duration_minutes),
            price: Number(newType.value.price),
        });
        emit('type-created', data.lesson_type);
        form.value.lesson_type_uuid = data.lesson_type.uuid;
        newType.value = { name: '', duration_minutes: 60, price: '' };
        addingType.value = false;
    } catch (e) {
        typeError.value = e.message;
    }
}
</script>

<template>
    <form class="space-y-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" @submit.prevent="submit">
        <h2 v-if="isEdit" class="text-sm font-semibold">Lektion bearbeite</h2>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

        <div class="text-sm">
            <div class="flex items-center justify-between">
                <span class="font-medium">Kund:in</span>
                <button
                    type="button"
                    class="text-xs font-semibold text-green-800 underline"
                    @click="addingContact = !addingContact"
                >
                    {{ addingContact ? 'Abbräche' : '+ Neui Kund:in' }}
                </button>
            </div>
            <select v-if="!addingContact" v-model="form.contact_id" class="mt-1 w-full rounded-lg border border-stone-300 p-2.5">
                <option value="">— kei Kund:in —</option>
                <option v-for="contact in contacts" :key="contact.id" :value="contact.id">
                    {{ contact.name }}
                </option>
            </select>
            <div v-else class="mt-1 space-y-2 rounded-lg border border-green-200 bg-green-50 p-2">
                <p v-if="contactError" class="text-xs text-red-700">{{ contactError }}</p>
                <input
                    v-model="newContact.name"
                    type="text"
                    placeholder="Name"
                    class="w-full rounded-lg border border-stone-300 p-2"
                >
                <input
                    v-model="newContact.phone"
                    type="tel"
                    inputmode="tel"
                    placeholder="Telefon (z.B. 079 123 45 67)"
                    class="w-full rounded-lg border border-stone-300 p-2"
                >
                <button
                    type="button"
                    class="w-full rounded-lg bg-green-700 py-2 text-xs font-semibold text-white active:bg-green-800 disabled:opacity-50"
                    :disabled="!newContact.name || !newContact.phone"
                    @click="addContact"
                >
                    Kund:in erfasse
                </button>
            </div>
        </div>

        <div class="text-sm">
            <div class="flex items-center justify-between">
                <span class="font-medium">Lektionstyp</span>
                <button
                    type="button"
                    class="text-xs font-semibold text-green-800 underline"
                    @click="addingType = !addingType"
                >
                    {{ addingType ? 'Abbräche' : '+ Neue Typ' }}
                </button>
            </div>
            <select v-if="!addingType" v-model="form.lesson_type_uuid" class="mt-1 w-full rounded-lg border border-stone-300 p-2.5">
                <option value="">— kein Typ —</option>
                <option v-for="type in lessonTypes" :key="type.uuid" :value="type.uuid">
                    {{ type.name }} ({{ type.duration_minutes }} Min)
                </option>
            </select>
            <div v-else class="mt-1 space-y-2 rounded-lg border border-green-200 bg-green-50 p-2">
                <p v-if="typeError" class="text-xs text-red-700">{{ typeError }}</p>
                <input
                    v-model="newType.name"
                    type="text"
                    placeholder="Name (z.B. Privatstund 60min)"
                    class="w-full rounded-lg border border-stone-300 p-2"
                >
                <div class="grid grid-cols-2 gap-2">
                    <input
                        v-model="newType.duration_minutes"
                        type="number"
                        min="5"
                        max="480"
                        placeholder="Minute"
                        class="w-full rounded-lg border border-stone-300 p-2"
                    >
                    <input
                        v-model="newType.price"
                        type="number"
                        step="0.05"
                        min="0"
                        placeholder="Priis CHF"
                        class="w-full rounded-lg border border-stone-300 p-2"
                    >
                </div>
                <button
                    type="button"
                    class="w-full rounded-lg bg-green-700 py-2 text-xs font-semibold text-white active:bg-green-800 disabled:opacity-50"
                    :disabled="!newType.name || newType.price === ''"
                    @click="addType"
                >
                    Typ erfasse
                </button>
            </div>
        </div>

        <label class="block text-sm">
            <span class="font-medium">Datum &amp; Zyt</span>
            <input
                v-model="form.starts_at"
                type="datetime-local"
                required
                class="mt-1 w-full rounded-lg border border-stone-300 p-2.5"
            >
            <span v-if="fieldErrors.starts_at" class="text-red-600">{{ fieldErrors.starts_at[0] }}</span>
        </label>

        <div class="grid grid-cols-2 gap-3">
            <label class="block text-sm">
                <span class="font-medium">Priis (CHF)</span>
                <input
                    v-model="form.price"
                    type="number"
                    step="0.05"
                    min="0"
                    inputmode="decimal"
                    class="mt-1 w-full rounded-lg border border-stone-300 p-2.5"
                >
            </label>
            <label class="block text-sm">
                <span class="font-medium">Ort</span>
                <input v-model="form.location" type="text" class="mt-1 w-full rounded-lg border border-stone-300 p-2.5">
            </label>
        </div>

        <label class="block text-sm">
            <span class="font-medium">Titel (optional)</span>
            <input
                v-model="form.title"
                type="text"
                placeholder="süsch: Lektionstyp bzw. „Reitstunde""
                class="mt-1 w-full rounded-lg border border-stone-300 p-2.5"
            >
        </label>

        <label class="block text-sm">
            <span class="font-medium">Notize</span>
            <textarea v-model="form.notes" rows="2" class="mt-1 w-full rounded-lg border border-stone-300 p-2.5"></textarea>
        </label>

        <button
            type="submit"
            class="w-full rounded-xl bg-green-700 py-3 text-sm font-semibold text-white active:bg-green-800 disabled:opacity-50"
            :disabled="saving || !form.starts_at"
        >
            {{ saving ? 'Speichere…' : (isEdit ? 'Änderige speichere' : 'Lektion plane') }}
        </button>
    </form>
</template>
