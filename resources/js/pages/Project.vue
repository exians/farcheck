<script setup lang="ts">
import { Link, usePage, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, Globe, History, Pencil, Plus, Settings2 } from '@lucide/vue';
import MonitorSummary from '@/components/MonitorSummary.vue';
import Panel from '@/components/Panel.vue';
import ReadingStatus from '@/components/ReadingStatus.vue';
import { Button } from '@/components/ui/button';
import type { Account, Project, Reading, Site, Summary } from '@/types';

const props = defineProps<{ project: Project; canEdit: boolean; sites: Site[]; latest: Record<number, Reading[]>; summaries: Record<number, Summary>; timezone: string }>();
const admin = usePage<{ account: Account }>().props.account.is_admin;
const path = '/projects/' + props.project.id;
usePoll(5000, { only: ['sites', 'latest', 'summaries', 'canEdit', 'timezone'] });
</script>

<template>
    <Panel :title="project.name" :subtitle="canEdit ? 'Сайты проекта' : 'Сайты проекта · Только просмотр'">
        <template #back><Link href="/projects" class="text-link mb-4"><ArrowLeft /> Все проекты</Link></template>
        <template #actions>
            <div class="flex flex-wrap gap-3">
                <Button as-child variant="outline"><Link :href="path + '/incidents'"><History /> Инциденты</Link></Button>
                <Button v-if="admin" as-child variant="outline"><Link :href="path + '/edit'"><Settings2 /> Настройки проекта</Link></Button>
                <Button v-if="canEdit" as-child><Link :href="path + '/sites/create'"><Plus /> Добавить сайт</Link></Button>
            </div>
        </template>
        <section v-if="!sites.length" class="panel flex flex-col items-center gap-4 py-14">
            <Globe class="size-12 rounded-xl bg-teal-50 p-3 text-teal-700" />
            <h2>В проекте пока нет сайтов</h2>
        </section>
        <div v-else class="panel divide-y">
            <article v-for="site in sites" :key="site.id" class="grid items-center gap-5 p-5 lg:grid-cols-[2fr_3fr_auto]">
                <div class="min-w-0">
                    <h2 class="wrap-anywhere"><Link :href="path + '/sites/' + site.id" class="hover:underline">{{ site.name }}</Link></h2>
                    <p class="mt-1 truncate text-sm text-slate-500" :title="site.url">{{ site.url }}</p>
                </div>
                <div class="min-w-0 space-y-4 text-sm">
                    <div v-for="rule in site.monitors" :key="rule.type" class="space-y-2">
                        <div class="flex flex-wrap items-baseline gap-2">
                            <span class="font-medium">{{ rule.type === 'http' ? 'Доступность' : 'Сертификат' }}</span>
                            <span v-if="!rule.enabled" class="text-slate-500">Контроль отключён</span>
                            <MonitorSummary v-else :summary="summaries[rule.id]" :timezone="timezone" :journal="path + '/incidents'" />
                        </div>
                        <div v-if="rule.enabled && !site.paused" class="flex flex-wrap gap-x-4 gap-y-1">
                            <div v-for="row in latest[site.id]?.filter(item => item.type === rule.type)" :key="row.id"
                                class="flex min-w-0 flex-wrap items-center gap-1.5 text-xs text-slate-600" :title="new Date(row.time * 1000).toLocaleString('ru-RU', { timeZone: timezone })">
                                <span class="wrap-anywhere">{{ row.worker }}</span><ReadingStatus :reading="row" />
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button as-child variant="outline" size="sm"><Link :href="path + '/sites/' + site.id">Результаты</Link></Button>
                    <Button v-if="canEdit" as-child variant="ghost" size="sm">
                        <Link :href="path + '/sites/' + site.id + '/edit'"><Pencil /> Изменить</Link>
                    </Button>
                </div>
            </article>
        </div>
    </Panel>
</template>
