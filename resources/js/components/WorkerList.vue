<script setup lang="ts">
import type { Worker } from '@/types';
defineProps<{ workers: Worker[]; error?: string }>();
const selected = defineModel<number[]>({ required: true });
</script>

<template>
    <fieldset>
        <legend class="mb-3 text-sm font-medium">Точки мониторинга</legend>
        <div class="flex flex-wrap gap-3">
            <label v-for="worker in workers" :key="worker.id" class="check rounded-lg border px-3 py-2 has-checked:border-teal-600 has-checked:bg-teal-50">
                <input type="checkbox" :value="worker.id" v-model="selected" /> {{ worker.name }}
            </label>
        </div>
        <p v-if="error" role="alert" class="mt-2 text-sm text-red-700">{{ error }}</p>
    </fieldset>
</template>
