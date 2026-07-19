<script setup>
import { ref } from 'vue';
import { api } from '../api.js';
import { formatMoney } from '../format.js';

defineProps({
    lessonTypes: { type: Array, required: true },
});

const emit = defineEmits(['changed']);

const form = ref({ name: '', duration_minutes: 60, price: '' });
const saving = ref(false);
const error = ref(null);

async function submit() {
    saving.value = true;
    error.value = null;
    try {
        await api.post('/lessons/api/lesson-types', {
            name: form.value.name,
            duration_minutes: Number(form.value.duration_minutes),
            price: Number(form.value.price),
        });
        form.value = { name: '', duration_minutes: 60, price: '' };
        emit('changed');
    } catch (e) {
        error.value = e.message;
    } finally {
        saving.value = false;
    }
}

async function deactivate(type) {
    error.value = null;
    try {
        await api.delete(`/lessons/api/lesson-types/${type.uuid}`);
        emit('changed');
    } catch (e) {
        error.value = e.message;
    }
}
</script>

<template>
    <div class="space-y-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
        <h2 class="text-sm font-semibold">Lektionstype</h2>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

        <ul class="divide-y divide-stone-100">
            <li v-for="type in lessonTypes" :key="type.uuid" class="flex items-center justify-between py-2 text-sm">
                <span>{{ type.name }} · {{ type.duration_minutes }} Min · {{ formatMoney(type.price, type.currency) }}</span>
                <button
                    type="button"
                    class="text-stone-400 underline active:text-stone-600"
                    @click="deactivate(type)"
                >
                    Deaktiviere
                </button>
            </li>
        </ul>

        <form class="grid grid-cols-[1fr_5rem_6rem_auto] items-end gap-2" @submit.prevent="submit">
            <label class="block text-xs">
                <span class="font-medium">Name</span>
                <input v-model="form.name" type="text" required class="mt-1 w-full rounded-lg border border-stone-300 p-2">
            </label>
            <label class="block text-xs">
                <span class="font-medium">Min</span>
                <input v-model="form.duration_minutes" type="number" min="5" max="480" required class="mt-1 w-full rounded-lg border border-stone-300 p-2">
            </label>
            <label class="block text-xs">
                <span class="font-medium">Priis</span>
                <input v-model="form.price" type="number" step="0.05" min="0" required class="mt-1 w-full rounded-lg border border-stone-300 p-2">
            </label>
            <button
                type="submit"
                class="rounded-lg bg-green-700 px-3 py-2 text-sm font-semibold text-white active:bg-green-800 disabled:opacity-50"
                :disabled="saving"
            >
                +
            </button>
        </form>
    </div>
</template>
