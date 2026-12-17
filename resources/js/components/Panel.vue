<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { FolderKanban, LayoutDashboard, LogOut, RadioTower, Settings, Users } from '@lucide/vue';
import { Button } from '@/components/ui/button';
defineProps<{ title: string; subtitle?: string }>();
const page = usePage<{ account: { name: string; is_admin: boolean }; notice?: string }>();
const links = [
    { href: '/', title: 'Дашборд', icon: LayoutDashboard },
    { href: '/projects', title: 'Проекты', icon: FolderKanban },
    { href: '/workers', title: 'Точки', icon: RadioTower, admin: true },
    { href: '/users', title: 'Пользователи', icon: Users, admin: true },
    { href: '/settings', title: 'Настройки', icon: Settings, admin: true },
];
</script>

<template>
    <Head :title="title" />
    <header class="border-b bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-6 px-5 sm:px-8">
            <Link href="/" class="flex items-center gap-2 py-4 text-lg font-semibold tracking-tight">
                <img src="/favicon.svg" alt="" class="size-8" /> Farcheck
            </Link>
            <nav class="order-3 flex w-full gap-5 overflow-auto xl:order-none xl:mr-auto xl:w-auto">
                <Link v-for="link in links.filter(item => !item.admin || page.props.account.is_admin)" :key="link.href"
                    :href="link.href" class="flex shrink-0 items-center gap-2 border-b-2 py-4 text-sm font-medium xl:py-6"
                    :class="(link.href === '/' ? page.component === 'Dashboard' : page.url.startsWith(link.href)) ? 'border-teal-700 text-teal-800' : 'border-transparent text-slate-500 hover:text-slate-900'">
                    <component :is="link.icon" class="size-4" /> {{ link.title }}
                </Link>
            </nav>
            <div class="flex items-center gap-3">
                <span class="hidden max-w-40 truncate text-sm font-medium sm:block">{{ page.props.account.name }}</span>
                <Button as-child variant="ghost" size="sm">
                    <Link href="/logout" method="post" as="button"><LogOut /> Выйти</Link>
                </Button>
            </div>
        </div>
    </header>
    <main class="mx-auto px-5 py-8 sm:px-8" :class="page.component === 'Dashboard' ? 'max-w-7xl' : 'max-w-6xl sm:py-12'">
        <slot name="back" />
        <div class="mb-7 flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <h1 class="wrap-anywhere">{{ title }}</h1>
                <p v-if="subtitle" class="mt-2 text-sm text-slate-600">{{ subtitle }}</p>
            </div>
            <slot name="actions" />
        </div>
        <p v-if="page.props.notice" role="status" class="mb-5 rounded-lg bg-teal-50 px-4 py-3 text-sm text-teal-900">{{ page.props.notice }}</p>
        <slot />
    </main>
</template>
