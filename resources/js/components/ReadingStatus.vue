<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { Reading } from '@/types';

defineProps<{ reading: Reading }>();

const states = {
    pending: ['Ожидание', 'bg-sky-50 text-sky-800'],
    ok: ['Успешно', 'bg-teal-50 text-teal-800'],
    failed: ['Ошибка', 'bg-rose-50 text-rose-800'],
    warning: ['Скоро истекает', 'bg-amber-50 text-amber-900'],
    missing: ['Нет данных', 'bg-slate-100 text-slate-700'],
};
</script>

<template>
    <Badge :class="states[reading.status][1]">
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        {{ states[reading.status][0] }}<template v-if="reading.http_code"> · {{ reading.http_code }}</template>
    </Badge>
</template>
