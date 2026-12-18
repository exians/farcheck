<script setup lang="ts">
import { Link, router, usePage, usePoll } from '@inertiajs/vue3';
import {
    ArrowUpRight, ChevronRight, CircleCheck, CircleX, FolderKanban, Globe, Plus, RadioTower,
    RefreshCw, Search, Server, ShieldCheck, TriangleAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import DashboardChart from '@/components/DashboardChart.vue';
import MonitorBadge from '@/components/MonitorBadge.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { workerStates, type Account, type Project, type Summary } from '@/types';

type SiteRow = {
    id: number;
    name: string;
    project_id: number;
    http: Summary['status'];
    time: number | null;
    tls: Summary['status'] | 'disabled' | null;
    incidents: ('http' | 'tls')[];
};
type Point = { id: number; name: string; status: keyof typeof workerStates; lastSeen: number | null };
const props = defineProps<{
    projects: Project[];
    selected: number;
    timezone: string;
    overview: {
        updated: number;
        hours: number;
        counts: { all: number; up: number; failed: number; incidents: number };
        sites: SiteRow[];
        workers: Point[];
        response: (number | null)[];
    };
}>();
const page = usePage<{ account: Account }>();
const cards = [
    { key: 'all', label: 'Всего сайтов', icon: Globe, color: 'bg-blue-50 text-blue-600' },
    { key: 'up', label: 'Доступны', icon: CircleCheck, color: 'bg-teal-50 text-teal-700' },
    { key: 'failed', label: 'Сбои HTTP', icon: CircleX, color: 'bg-rose-50 text-rose-600' },
    { key: 'incidents', label: 'Открытые инциденты', icon: TriangleAlert, color: 'bg-amber-50 text-amber-600' },
] as const;
const projectsById = computed(() => new Map(props.projects.map(project => [project.id, project.name])));
const online = computed(() => props.overview.workers.filter(point => point.status === 'online').length);
const search = ref('');
const filter = ref<'all' | 'up' | 'partial' | 'down' | 'failed' | 'incidents' | 'missing' | 'paused' | 'tls'>('all');
const refreshing = ref(false);
const rows = computed(() => {
    const query = search.value.trim().toLowerCase();
    return props.overview.sites.filter(site => {
        if (query && ![site.name, projectsById.value.get(site.project_id)].some(name => name?.toLowerCase().includes(query))) return false;
        switch (filter.value) {
            case 'all': return true;
            case 'failed': return ['down', 'partial'].includes(site.http);
            case 'incidents': return site.incidents.length > 0;
            case 'missing': return ['unknown', 'insufficient'].includes(site.http);
            case 'tls': return ['warning', 'down', 'partial'].includes(site.tls ?? '');
            default: return site.http === filter.value;
        }
    });
});
const clock = computed(() => new Intl.DateTimeFormat('ru-RU', { timeZone: props.timezone, timeStyle: 'medium' }));
const date = computed(() => new Intl.DateTimeFormat('ru-RU', { timeZone: props.timezone, dateStyle: 'short' }));
function time(timestamp: number) {
    const day = date.value.format(timestamp * 1000);
    if (day !== date.value.format(props.overview.updated * 1000)) return day;
    return clock.value.format(timestamp * 1000);
}
function fullTime(timestamp: number) {
    return new Date(timestamp * 1000).toLocaleString('ru-RU', { timeZone: props.timezone }) + ' · ' + props.timezone;
}
function change(project: number, hours: number) {
    router.get('/', { ...(project && { project }), hours }, { preserveState: true, preserveScroll: true, replace: true });
}
function reset() {
    filter.value = 'all';
    search.value = '';
}
const only = ['overview', 'projects', 'selected', 'timezone', 'account'];
function refresh() {
    refreshing.value = true;
    router.reload({ only, onFinish: () => refreshing.value = false });
}
usePoll(15000, { only });
</script>

<template>
    <Panel title="Дашборд">
        <template #actions>
            <div v-if="projects.length" class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                <span class="flex items-center gap-2 text-xs text-slate-500 tabular-nums" :title="timezone">
                    <span class="size-2 rounded-full bg-teal-500" /> Обновлено в {{ time(overview.updated) }}
                </span>
                <Button variant="outline" size="icon" :disabled="refreshing" aria-label="Обновить данные" title="Обновить данные" @click="refresh">
                    <RefreshCw :class="{ 'animate-spin': refreshing }" />
                </Button>
                <label class="relative w-full sm:w-52">
                    <FolderKanban class="pointer-events-none absolute top-3 left-3 size-4 text-slate-500" />
                    <select class="truncate pl-9" aria-label="Проект" :value="selected"
                        @change="reset(); change(Number(($event.target as HTMLSelectElement).value), overview.hours)">
                        <option :value="0">Все проекты</option>
                        <option v-for="project in projects" :key="project.id" :value="project.id">{{ project.name }}</option>
                    </select>
                </label>
            </div>
        </template>
        <div v-if="!overview.sites.length" class="panel grid justify-items-center gap-4 px-5 py-16 text-center">
            <Globe class="size-14 rounded-2xl bg-teal-50 p-3 text-teal-700" />
            <template v-if="!projects.length">
                <h2 class="text-xl">{{ page.props.account.is_admin ? 'Создайте первый проект' : 'Пока нет доступных проектов' }}</h2>
                <p class="text-sm text-slate-600">{{ page.props.account.is_admin ? 'Выберите точки мониторинга, затем добавьте сайт.' : 'Обратитесь к администратору за доступом.' }}</p>
                <Button v-if="page.props.account.is_admin" as-child><Link href="/projects/create"><Plus /> Создать проект</Link></Button>
            </template>
            <template v-else>
                <h2 class="text-xl">Пока нет сайтов для мониторинга</h2>
                <Button as-child><Link :href="selected ? '/projects/' + selected : '/projects'">{{ selected ? 'Открыть проект' : 'Перейти к проектам' }} <ChevronRight /></Link></Button>
            </template>
        </div>
        <div v-else class="grid gap-5">
            <div class="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                <button v-for="card in cards" :key="card.key" class="panel flex items-start justify-between gap-2 p-4 text-left transition hover:border-teal-500 sm:p-5"
                    :aria-pressed="filter === card.key" :class="{ 'ring-2 ring-teal-600': filter === card.key && filter !== 'all' }"
                    @click="search = ''; filter = filter === card.key ? 'all' : card.key">
                    <span class="flex flex-col justify-between gap-2 self-stretch">
                        <span class="text-xs font-medium text-slate-600 sm:text-sm">{{ card.label }}</span>
                        <strong class="text-3xl font-semibold tracking-tight tabular-nums">{{ overview.counts[card.key] }}</strong>
                    </span>
                    <component :is="card.icon" class="size-8 shrink-0 rounded-xl p-1.5 sm:size-11 sm:p-2.5" :class="card.color" />
                </button>
            </div>

            <div class="grid gap-5 lg:grid-cols-[1.9fr_1fr]">
                <DashboardChart :response="overview.response" :hours="overview.hours" :updated="overview.updated" :timezone="timezone"
                    @change="change(selected, $event)" />
                <section class="panel p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2"><RadioTower class="size-5 text-teal-700" /> Точки мониторинга</h2>
                        <Link v-if="page.props.account.is_admin" href="/workers" class="text-link" aria-label="Управление точками"><ArrowUpRight /></Link>
                    </div>
                    <p class="mt-2 text-sm text-slate-500">На связи {{ online }} из {{ overview.workers.length }}</p>
                    <ul class="mt-3 max-h-52 divide-y divide-slate-100 overflow-auto">
                        <li v-for="point in overview.workers" :key="point.id" class="flex items-center gap-3 py-3 text-sm">
                            <Server class="size-9 shrink-0 rounded-lg bg-slate-100 p-2 text-slate-500" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium" :title="point.name">{{ point.name }}</p>
                                <p class="mt-0.5 text-xs text-slate-500" :title="point.lastSeen ? fullTime(point.lastSeen) : undefined">
                                    {{ point.lastSeen ? 'Связь · ' + time(point.lastSeen) : 'Связи ещё не было' }}
                                </p>
                            </div>
                            <span class="flex max-w-32 items-center gap-1.5 text-xs font-medium"
                                :class="point.status === 'online' ? 'text-teal-700' : point.status === 'offline' ? 'text-rose-700' : 'text-slate-500'">
                                <span class="size-1.5 shrink-0 rounded-full bg-current" /> {{ workerStates[point.status] }}
                            </span>
                        </li>
                    </ul>
                    <p v-if="!overview.workers.length" class="py-10 text-center text-sm text-slate-500">Сайтам не назначены точки</p>
                </section>
            </div>

            <section class="panel">
                <div class="flex flex-wrap items-center gap-3 p-5 sm:px-6">
                    <h2 class="mr-auto flex items-center gap-2">Сайты <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ rows.length }}</span></h2>
                    <label class="relative w-full sm:w-60">
                        <Search class="absolute top-3 left-3 size-4 text-slate-400" />
                        <input v-model="search" type="search" class="pl-9" placeholder="Найти сайт или проект" aria-label="Найти сайт или проект" />
                    </label>
                    <select v-model="filter" aria-label="Фильтр сайтов" class="sm:w-52">
                        <option value="all">Все статусы</option>
                        <option value="up">Доступны</option>
                        <option value="partial">Ограничен</option>
                        <option value="down">Недоступен</option>
                        <option value="failed">Сбои HTTP</option>
                        <option value="incidents">С инцидентами</option>
                        <option value="tls">Проблемы TLS</option>
                        <option value="missing">Неполные данные HTTP</option>
                        <option value="paused">На паузе</option>
                    </select>
                </div>
                <div class="hidden grid-cols-[1.5fr_1fr_1fr_0.8fr_0.8fr_1rem] gap-4 border-y bg-slate-50/80 px-6 py-3 text-xs font-medium text-slate-500 lg:grid">
                    <span>Сайт / Проект</span><span>Доступность</span><span>Сертификат</span><span>Инциденты</span><span>Сводка HTTP</span>
                </div>
                <div class="divide-y">
                    <article v-for="site in rows" :key="site.id" class="grid items-center gap-3 px-5 py-4 text-sm hover:bg-slate-50/60 lg:grid-cols-[1.5fr_1fr_1fr_0.8fr_0.8fr_1rem] lg:gap-4 lg:px-6">
                        <div class="flex min-w-0 items-center gap-3">
                            <Globe class="size-9 shrink-0 rounded-lg bg-slate-100 p-2 text-slate-500" />
                            <div class="min-w-0">
                                <Link :href="'/projects/' + site.project_id + '/sites/' + site.id" class="block truncate font-semibold hover:text-teal-700 hover:underline" :title="site.name">{{ site.name }}</Link>
                                <Link :href="'/projects/' + site.project_id" class="block truncate text-xs text-slate-500 hover:underline">{{ projectsById.get(site.project_id) }}</Link>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2"><span class="text-slate-500 lg:hidden">Доступность</span><MonitorBadge :status="site.http" /></div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 lg:hidden">Сертификат</span>
                            <span v-if="!site.tls || site.tls === 'disabled'" class="text-slate-500">{{ site.tls ? 'Отключён' : '—' }}</span>
                            <span v-else-if="site.tls === 'up'" class="flex items-center gap-1.5 text-teal-700"><ShieldCheck class="size-4" /> Действует</span>
                            <MonitorBadge v-else :status="site.tls" />
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 lg:hidden">Инциденты</span>
                            <Link v-if="site.incidents.length" :href="'/projects/' + site.project_id + '/incidents'" class="text-link gap-1 text-rose-700">
                                <TriangleAlert /> {{ site.incidents.join(', ').toUpperCase() }}
                            </Link>
                            <span v-else class="text-slate-400">—</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 text-slate-500 tabular-nums" :title="site.time ? fullTime(site.time) : undefined">
                            <span class="lg:hidden">Сводка HTTP</span>{{ site.time ? time(site.time) : '—' }}
                        </div>
                        <Link :href="'/projects/' + site.project_id + '/sites/' + site.id" class="text-link lg:text-slate-400 lg:hover:text-teal-800" :aria-label="'Результаты · ' + site.name">
                            <span class="lg:hidden">Результаты</span><ChevronRight />
                        </Link>
                    </article>
                </div>
                <div v-if="!rows.length" class="space-y-3 p-10 text-center text-sm text-slate-500">
                    <p>Сайты не найдены</p>
                    <Button variant="outline" @click="reset">Сбросить фильтры</Button>
                </div>
            </section>
        </div>
    </Panel>
</template>
