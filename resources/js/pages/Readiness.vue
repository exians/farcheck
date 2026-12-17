<script setup lang="ts">
import { Head, router, usePoll } from '@inertiajs/vue3';
import { Check, Clock3, Database, Layers, RefreshCw, Workflow, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    database: boolean;
    redis: boolean;
    heartbeat: boolean;
}>();

const services = computed(() => [
    { title: 'PostgreSQL', icon: Database, ok: props.database },
    { title: 'Redis', icon: Layers, ok: props.redis },
    { title: 'Планировщик и Horizon', icon: Workflow, ok: props.heartbeat, pending: props.redis },
]);
const ready = computed(() => services.value.every(service => service.ok));
const refreshing = ref(false);

usePoll(10000);

function refresh() {
    refreshing.value = true;
    router.reload({ onFinish: () => { refreshing.value = false; } });
}
</script>

<template>
    <Head title="Состояние системы" />
    <main class="flex min-h-dvh items-center justify-center bg-slate-50 px-4 py-10 text-slate-950">
        <div class="w-full max-w-lg">
            <div class="mb-6 flex items-center gap-3 text-xl font-semibold tracking-tight">
                <img src="/favicon.svg" alt="" class="size-9" />
                Farcheck
            </div>
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                <div aria-live="polite">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ ready ? 'Система готова' : 'Проверка системы' }}
                    </h1>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        <template v-if="ready">Сервисы доступны. Фоновое задание выполнено.</template>
                        <template v-else-if="!database || !redis">Проверьте состояние контейнеров и журнал запуска.</template>
                        <template v-else>Ожидаем фоновое задание. Планировщик отправляет его раз в минуту.</template>
                    </p>
                </div>
                <ul class="my-5 divide-y border-y">
                    <li v-for="item in services" :key="item.title" class="flex items-center gap-3 py-4 text-sm">
                        <component :is="item.icon" class="size-5 shrink-0 text-slate-500" />
                        <span class="mr-auto font-medium">{{ item.title }}</span>
                        <Badge v-if="item.ok" class="bg-emerald-50 text-emerald-800">
                            <Check /> Работает
                        </Badge>
                        <Badge v-else-if="item.pending" class="bg-amber-50 text-amber-800">
                            <Clock3 /> Ожидание
                        </Badge>
                        <Badge v-else class="bg-red-50 text-red-800">
                            <X /> Нет связи
                        </Badge>
                    </li>
                </ul>
                <footer class="flex flex-wrap items-center justify-between gap-3">
                    <span class="text-xs text-slate-500">Обновление каждые 10 секунд</span>
                    <Button variant="outline" size="sm" :disabled="refreshing" @click="refresh">
                        <RefreshCw :class="{ 'animate-spin': refreshing }" /> Обновить
                    </Button>
                </footer>
            </section>
        </div>
    </main>
</template>
