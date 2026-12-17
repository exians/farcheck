<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, History } from '@lucide/vue';
import Panel from '@/components/Panel.vue';
import { Badge } from '@/components/ui/badge';
import type { Project } from '@/types';

type Snapshot = {
    id: number;
    scope: 'full' | 'partial' | 'closed';
    affected: { id: number; name: string; first: number; confirmed: number }[];
};
type Incident = Snapshot & {
    site_id: number | null;
    site_name: string;
    type: 'http' | 'tls';
    started_at: string;
    confirmed_at: string;
    ended_at: string | null;
    end_reason: string | null;
    duration: number;
    transitions: (Snapshot & { reason: string; occurred_at: string })[];
};
const props = defineProps<{
    project: Project;
    incidents: { data: Incident[]; current_page: number; prev_page_url: string | null; next_page_url: string | null };
    timezone: string;
}>();
const back = '/projects/' + props.project.id;
const reasons: Record<string, string> = {
    opened: 'Сбой подтверждён', coverage_changed: 'Изменился охват', recovered: 'Работа восстановлена',
    assignments_changed: 'Изменён состав точек', unassigned: 'Снято назначение точки',
    paused: 'Проверки приостановлены', disabled: 'Контроль отключён',
    target_changed: 'Адрес изменён', site_deleted: 'Сайт удалён',
};
const scope = { full: 'Полный сбой', partial: 'Частичный сбой', closed: 'Завершён' };
function time(value: string | number) {
    return new Date(typeof value === 'number' ? value * 1000 : value).toLocaleString('ru-RU', { timeZone: props.timezone });
}
function duration(seconds: number) {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds / 60) % 60;
    return (hours ? hours + ' ч ' : '') + (minutes || hours ? minutes + ' мин ' : '') + seconds % 60 + ' с';
}
usePoll(5000, { only: ['incidents', 'timezone'] });
</script>

<template>
    <Panel title="Инциденты" :subtitle="project.name + ' · ' + timezone + ' · Сначала открытые'">
        <template #back><Link :href="back" class="text-link mb-4"><ArrowLeft /> К сайтам проекта</Link></template>
        <div v-if="!incidents.data.length" class="panel grid justify-items-center gap-3 p-12 text-center">
            <History class="size-8 text-teal-700" />
            <h2>Инцидентов пока нет</h2>
            <p class="text-sm text-slate-600">Инцидент откроется после двух ошибок подряд в одной точке.</p>
        </div>
        <div class="grid gap-4 text-sm">
            <article v-for="item in incidents.data" :key="item.id" class="panel p-5">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="wrap-anywhere">
                        <Link v-if="item.site_id" :href="back + '/sites/' + item.site_id" class="hover:underline">{{ item.site_name }}</Link>
                        <span v-else>{{ item.site_name }}</span>
                    </h2>
                    <span class="text-slate-600">#{{ item.id }} · {{ item.type === 'http' ? 'Доступность' : 'Сертификат TLS' }}</span>
                    <Badge :class="item.ended_at ? 'bg-slate-100 text-slate-700' : 'bg-rose-50 text-rose-800'">
                        {{ item.ended_at ? 'Завершён' : 'Открыт' }} · {{ scope[item.scope] }}
                    </Badge>
                    <span class="text-slate-600 tabular-nums">Длительность · {{ duration(item.duration) }}</span>
                </div>
                <p class="mt-3 wrap-anywhere">{{ item.ended_at ? 'Перед завершением' : 'Затронуты' }} · {{ item.affected.map(point => point.name).join(', ') }}</p>
                <dl class="my-4 grid gap-3 rounded-lg bg-slate-50 p-4 tabular-nums sm:grid-cols-3">
                    <div><dt class="mb-1 text-xs text-slate-500">Первая ошибка</dt><dd>{{ time(item.started_at) }}</dd></div>
                    <div><dt class="mb-1 text-xs text-slate-500">Подтверждение</dt><dd>{{ time(item.confirmed_at) }}</dd></div>
                    <div><dt class="mb-1 text-xs text-slate-500">{{ item.end_reason ? reasons[item.end_reason] : 'Завершение' }}</dt>
                        <dd>{{ item.ended_at ? time(item.ended_at) : '—' }}</dd></div>
                </dl>
                <details>
                    <summary class="cursor-pointer font-medium text-teal-800">История изменений · {{ item.transitions.length }}</summary>
                    <ol class="mt-3 divide-y">
                        <li v-for="event in item.transitions" :key="event.id" class="grid gap-1 py-3 sm:grid-cols-[11rem_1fr]">
                            <span class="text-slate-500 tabular-nums">{{ time(event.occurred_at) }}</span>
                            <div>{{ reasons[event.reason] }} · {{ scope[event.scope] }}
                                <p v-for="point in event.affected" :key="point.id" class="mt-1 wrap-anywhere text-xs text-slate-600">
                                    {{ point.name }} · Первая ошибка {{ time(point.first) }} · Подтверждение {{ time(point.confirmed) }}
                                </p>
                            </div>
                        </li>
                    </ol>
                </details>
            </article>
        </div>
        <nav v-if="incidents.prev_page_url || incidents.next_page_url" class="mt-5 flex items-center gap-4 text-sm">
            <Link v-if="incidents.prev_page_url" class="text-link" :href="incidents.prev_page_url">Назад</Link>
            Страница {{ incidents.current_page }}
            <Link v-if="incidents.next_page_url" class="text-link" :href="incidents.next_page_url">Далее</Link>
        </nav>
    </Panel>
</template>
