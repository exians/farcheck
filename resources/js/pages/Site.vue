<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, Globe, History, Pencil, ShieldCheck } from '@lucide/vue';
import MonitorSummary from '@/components/MonitorSummary.vue';
import ResponseChart from '@/components/ResponseChart.vue';
import Panel from '@/components/Panel.vue';
import ReadingStatus from '@/components/ReadingStatus.vue';
import { Button } from '@/components/ui/button';
import { workerStates, type Project, type Reading, type Site, type Summary } from '@/types';

const props = defineProps<{ project: Project; site: Site; canEdit: boolean; history: Reading[]; summaries: Record<number, Summary>; timezone: string }>();
const back = '/projects/' + props.project.id;
usePoll(5000, { only: ['site', 'history', 'summaries', 'canEdit', 'timezone'] });

const errors: Record<string, string> = {
    policy: 'Адрес запрещён сетевой политикой точки',
    worker: 'Внутренняя ошибка точки',
    no_result: 'Точка не прислала результат в срок',
    dns: 'Не удалось определить IP по DNS',
    connect: 'Не удалось подключиться к сайту',
    timeout: 'Истекло время ожидания ответа',
    handshake: 'Не удалось установить TLS-соединение',
    untrusted: 'Нет доверия к цепочке сертификатов',
    hostname: 'Сертификат выдан для другого имени',
    not_yet_valid: 'Срок действия сертификата ещё не начался',
    expired: 'Срок действия сертификата истёк',
    headers: 'Заголовки ответа превышают 64 КиБ',
    protocol: 'Некорректный ответ сервера',
};

function time(seconds: number) {
    return new Date(seconds * 1000).toLocaleString('ru-RU', { timeZone: props.timezone });
}

function lastMeasurement(worker: number) {
    const reading = props.history.find(row => row.worker_id === worker && row.status !== 'missing' && row.status !== 'pending');
    return reading ? 'Последнее измерение ' + time(reading.time) : 'Нет измерений в последних запусках';
}

function detail(row: Reading) {
    if (row.error) return errors[row.error];
    if (row.expires_at) return 'До ' + time(row.expires_at) + ' · ' + row.remaining_days + ' дн. на момент проверки';
    if (row.http_code) return 'HTTP ' + row.http_code;
    return 'Ожидаем ответ точки';
}
</script>

<template>
    <Panel :title="site.name">
        <template #back><Link :href="back" class="text-link mb-4"><ArrowLeft /> {{ project.name }}</Link></template>
        <template #actions>
            <div class="flex flex-wrap gap-3">
                <Button as-child variant="outline"><Link :href="back + '/incidents'"><History /> Инциденты проекта</Link></Button>
                <Button v-if="canEdit" as-child variant="outline">
                    <Link :href="back + '/sites/' + site.id + '/edit'"><Pencil /> Настройки сайта</Link>
                </Button>
            </div>
        </template>
        <p class="-mt-5 mb-7 wrap-anywhere text-sm text-slate-600">{{ site.url }}</p>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2>{{ site.paused ? 'Проверки на паузе' : 'Результаты проверок' }}</h2>
            <p class="text-sm text-slate-500">{{ timezone }} · Обновление каждые 5 с</p>
        </div>
        <div class="grid gap-6">
            <div v-if="!site.paused && site.workers.some(w => w.status !== 'online')" class="rounded-lg bg-amber-50 px-5 py-3 text-sm text-amber-950">
                <p v-for="worker in site.workers.filter(w => w.status !== 'online')" :key="worker.id" class="wrap-anywhere">
                    {{ worker.name }} · {{ worker.status && workerStates[worker.status] }} · {{ lastMeasurement(worker.id) }}
                </p>
            </div>
            <section v-for="rule in [...site.monitors].sort((a,b) => a.type.localeCompare(b.type))" :key="rule.type" class="panel">
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <h3 class="flex items-center gap-2 font-semibold">
                        <component :is="rule.type === 'http' ? Globe : ShieldCheck" class="size-5 text-teal-700" />
                        {{ rule.type === 'http' ? 'Доступность' : 'Сертификат TLS' }}
                    </h3>
                    <span class="text-sm text-slate-500">{{ rule.enabled ? 'Каждые ' + rule.interval_seconds + ' с · Таймаут ' + rule.timeout_seconds + ' с' : 'Контроль отключён' }}</span>
                </div>
                <MonitorSummary v-if="rule.enabled" class="px-5 pb-5" :summary="summaries[rule.id]" :timezone="timezone" :journal="back + '/incidents'" detailed />
                <template v-if="rule.enabled && !site.paused && site.workers.length">
                    <ResponseChart v-if="rule.type === 'http'" :workers="site.workers" :history="history" :interval="rule.interval_seconds" :timezone="timezone" />
                    <div v-if="!history.some(row => row.type === rule.type)" class="border-t p-5 text-sm text-slate-600">
                        Ожидаем первую проверку
                    </div>
                    <div v-else class="max-h-96 overflow-auto rounded-b-xl">
                        <table class="w-full text-left text-sm">
                            <thead class="sticky top-0 bg-slate-50 text-slate-600">
                                <tr>
                                    <th v-for="label in ['Время', 'Точка', 'Статус', 'Результат', 'Длительность']" :key="label"
                                        scope="col" class="px-5 py-3 font-medium">{{ label }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in history.filter(item => item.type === rule.type)" :key="row.id" class="border-t">
                                    <td class="px-5 py-4 whitespace-nowrap tabular-nums">{{ time(row.time) }}</td>
                                    <td class="min-w-32 wrap-anywhere px-5 py-4">{{ row.worker }}</td>
                                    <td class="px-5 py-4"><ReadingStatus :reading="row" /></td>
                                    <td class="min-w-52 px-5 py-4">{{ detail(row) }}</td>
                                    <td class="px-5 py-4 text-right whitespace-nowrap tabular-nums">{{ row.duration_ms === null ? '—' : row.duration_ms + ' мс' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </section>
        </div>
        <p class="mt-4 text-xs text-slate-500">До 50 запусков каждого правила из каждой точки. Для запусков без ответа указано время назначения. Выберите точку в легенде, чтобы выделить её график.</p>
    </Panel>
</template>
