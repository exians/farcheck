<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { Summary } from '@/types';

defineProps<{ status: Summary['status'] }>();
const states = {
    paused: ['На паузе', 'bg-slate-100 text-slate-600'],
    unknown: ['Нет данных', 'bg-slate-100 text-slate-700'],
    down: ['Недоступен', 'bg-rose-100 text-rose-900'],
    partial: ['Частичный сбой', 'bg-orange-100 text-orange-900'],
    insufficient: ['Недостаточно данных', 'bg-slate-100 text-slate-700'],
    warning: ['Предупреждение', 'bg-amber-100 text-amber-900'],
    up: ['Доступен', 'bg-teal-50 text-teal-800'],
};
</script>

<template>
    <Badge :class="states[status][1]">
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        {{ states[status][0] }}
    </Badge>
</template>
