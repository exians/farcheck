<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import MonitorBadge from '@/components/MonitorBadge.vue';
import type { Summary } from '@/types';

const props = defineProps<{ summary?: Summary; timezone: string; journal: string; detailed?: boolean }>();
function time(seconds: number) {
    return new Date(seconds * 1000).toLocaleString('ru-RU', { timeZone: props.timezone });
}
</script>

<template>
    <div v-if="summary" class="space-y-2 text-sm">
        <div class="flex flex-wrap items-center gap-2">
            <MonitorBadge :status="summary.status" />
            <span v-if="!summary.assigned" class="font-medium text-amber-800">Назначьте точку мониторинга</span>
            <span v-else-if="summary.time" class="text-xs text-slate-500 tabular-nums" :title="timezone">
                {{ summary.status === 'unknown' ? 'Последняя сводка · ' : '' }}{{ time(summary.time) }}
            </span>
            <span v-if="summary.total" class="text-xs font-medium text-sky-800">Ответили {{ summary.received }} из {{ summary.total }}</span>
        </div>
        <div v-if="summary.incident" class="rounded-lg bg-rose-50 px-3 py-2 text-rose-900">
            <Link :href="journal" class="font-semibold hover:underline">
                Инцидент #{{ summary.incident.id }} · {{ summary.incident.scope === 'full' ? 'Полный сбой' : 'Частичный сбой' }}
            </Link>
            <p class="mt-1 wrap-anywhere">{{ summary.incident.affected.map(p => p.name + (p.missing ? ' (нет свежих данных)' : '')).join(', ') }}</p>
            <p v-if="detailed" class="mt-1 text-xs">Первая ошибка {{ time(summary.incident.started) }} · Подтверждение {{ time(summary.incident.confirmed) }}</p>
        </div>
    </div>
</template>
