<script setup>
import { ref } from 'vue';

const props = defineProps({
    lesson: { type: Object, required: true },
    // For lessons without a customer (e.g. imported from Google) the sheet
    // offers a picker — invoicing needs one.
    contacts: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'confirm', 'cancel', 'no-show']);

const price = ref(props.lesson.price);
const contactId = ref(props.lesson.contact?.id ?? '');
</script>

<template>
    <div class="fixed inset-0 z-30 flex items-end justify-center bg-black/40" @click.self="emit('close')">
        <div class="w-full max-w-lg rounded-t-3xl bg-white p-5 pb-[calc(env(safe-area-inset-bottom)+1.25rem)]">
            <h2 class="text-lg font-bold">{{ lesson.title }}</h2>
            <p class="text-sm text-stone-500">{{ lesson.contact?.name ?? 'Ohni Kund:in' }}</p>

            <label v-if="!lesson.contact" class="mt-4 block text-sm">
                <span class="font-medium">Wär isch gritte? (für d Rechnig)</span>
                <select v-model="contactId" class="mt-1 w-full rounded-lg border border-stone-300 p-2.5">
                    <option value="">— kei Kund:in —</option>
                    <option v-for="contact in contacts" :key="contact.id" :value="contact.id">
                        {{ contact.name }}
                    </option>
                </select>
            </label>

            <label class="mt-4 block text-sm">
                <span class="font-medium">Priis für die Lektion (CHF)</span>
                <input
                    v-model="price"
                    type="number"
                    step="0.05"
                    min="0"
                    inputmode="decimal"
                    class="mt-1 w-full rounded-lg border border-stone-300 p-2.5 text-lg"
                >
            </label>

            <div class="mt-4 space-y-2">
                <button
                    type="button"
                    class="w-full rounded-xl bg-green-700 py-3 font-semibold text-white active:bg-green-800"
                    @click="emit('confirm', { price, contactId: contactId || null })"
                >
                    Bestätige ✓
                </button>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        class="rounded-xl bg-amber-100 py-3 font-semibold text-amber-800 active:bg-amber-200"
                        @click="emit('no-show')"
                    >
                        No-Show 🙈
                    </button>
                    <button
                        type="button"
                        class="rounded-xl bg-stone-200 py-3 font-semibold text-stone-700 active:bg-stone-300"
                        @click="emit('cancel')"
                    >
                        Absäge ✕
                    </button>
                </div>
                <button
                    type="button"
                    class="w-full py-2 text-sm font-medium text-stone-400"
                    @click="emit('close')"
                >
                    Abbräche
                </button>
            </div>
        </div>
    </div>
</template>
