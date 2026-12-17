<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Folder, FolderPlus, Plus } from '@lucide/vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import type { Account, Project } from '@/types';

defineProps<{ projects: (Project & { sites_count: number })[] }>();
const admin = usePage<{ account: Account }>().props.account.is_admin;
</script>

<template>
    <Panel title="Проекты" subtitle="Сайты и точки мониторинга, к которым у вас есть доступ.">
        <template v-if="admin && projects.length" #actions>
            <Button as-child><Link href="/projects/create"><Plus /> Новый проект</Link></Button>
        </template>
        <div v-if="!projects.length" class="panel flex flex-col items-center px-6 py-16 text-center">
            <FolderPlus class="mb-5 size-14 rounded-2xl bg-teal-50 p-3 text-teal-700" />
            <h2 class="text-xl">{{ admin ? 'Создайте первый проект' : 'Пока нет доступных проектов' }}</h2>
            <p class="mt-2 max-w-sm text-sm leading-6 text-slate-600">
                {{ admin ? 'Укажите название и выберите, откуда проверять сайты. Участников можно добавить позже.' : 'Обратитесь к администратору, чтобы получить доступ.' }}
            </p>
            <Button v-if="admin" as-child class="mt-6"><Link href="/projects/create"><Plus /> Создать проект</Link></Button>
        </div>
        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link v-for="project in projects" :key="project.id" :href="'/projects/' + project.id"
                class="panel group p-6 transition hover:border-teal-500 hover:shadow-sm">
                <div class="mb-5 flex items-center justify-between">
                    <Folder class="size-10 rounded-xl bg-teal-50 p-2.5 text-teal-700" />
                    <ArrowUpRight class="size-5 text-slate-400 group-hover:text-teal-700" />
                </div>
                <h2 class="wrap-anywhere text-lg">{{ project.name }}</h2>
                <p class="mt-1 text-sm text-slate-500">Сайтов в проекте — {{ project.sites_count }}</p>
            </Link>
        </div>
    </Panel>
</template>
