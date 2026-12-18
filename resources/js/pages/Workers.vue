<script setup lang="ts">
import { Link, router, useForm, usePoll } from '@inertiajs/vue3';
import { KeyRound, Pencil, Plus } from '@lucide/vue';
import { ref, watch } from 'vue';
import Field from '@/components/Field.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { workerStates as states, type Worker } from '@/types';

type Point = Worker & { status: keyof typeof states; last_seen_at: number | null; version: string | null };
const props = defineProps<{ workers: Point[]; timezone: string; externalUrl: string | null }>();
const name = ref('');
const busy = ref(false);
const error = ref('');
const editing = ref<number>();
const rename = useForm({ name: '' });
const issued = ref<{ id: number; code: string; url: string; expires_at: number }>();
const date = (time: number) => new Date(time * 1000).toLocaleString('ru-RU', { timeZone: props.timezone });

usePoll(5000, { only: ['workers', 'timezone', 'externalUrl'] });
watch(() => props.workers, workers => {
    const point = workers.find(w => w.id === issued.value?.id);
    if (point && point.status !== 'pairing') issued.value = undefined;
});

function edit(worker: Point) {
    editing.value = worker.id;
    rename.clearErrors();
    rename.name = worker.name;
}

function save() {
    rename.patch('/workers/' + editing.value, {
        preserveScroll: true,
        onSuccess: () => { editing.value = undefined; },
    });
}

async function issue(worker?: Point) {
    if (worker?.status === 'pairing' && !window.confirm('Заменить действующий код привязки для «' + worker.name + '»?')) return;
    busy.value = true;
    error.value = '';
    try {
        // Keep the one-time code out of Inertia history and session flash data.
        const token = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.slice(11);
        const response = await fetch(worker ? '/workers/' + worker.id + '/code' : '/workers', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token ?? '') },
            body: JSON.stringify(worker ? {} : { name: name.value }),
        });
        if (response.status === 422) {
            error.value = (await response.json()).message;
        } else if (response.ok) {
            issued.value = await response.json();
            if (!worker) name.value = '';
        } else throw new Error();
    } catch {
        error.value = 'Не удалось получить код. Проверьте список точек и запросите новый код.';
    } finally {
        busy.value = false;
        router.reload({ only: ['workers'] });
    }
}

function revoke(worker: Point) {
    if (window.confirm('Отозвать доступ для «' + worker.name + '»? Ключ и код перестанут работать. Назначения сохранятся.')) {
        router.delete('/workers/' + worker.id + '/access', { preserveScroll: true });
    }
}
</script>

<template>
    <Panel title="Точки мониторинга" subtitle="Если точка не запрашивает задания 90 секунд, она теряет связь. Это не означает сбой сайта.">
        <p v-if="error" role="alert" class="mb-5 text-sm text-red-700">{{ error }}</p>
        <div class="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
            <section class="panel divide-y">
                <article v-for="worker in workers" :key="worker.id" class="space-y-3 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="min-w-0 wrap-anywhere">{{ worker.name }} <span class="text-sm font-normal text-slate-500">#{{ worker.id }}</span></h2>
                        <span class="rounded-full px-3 py-1 text-xs font-medium"
                            :class="worker.status === 'online' ? 'bg-teal-50 text-teal-800' : worker.status === 'offline' ? 'bg-amber-50 text-amber-900' : 'bg-slate-100 text-slate-700'">
                            {{ states[worker.status] }}
                        </span>
                    </div>
                    <p class="text-sm text-slate-600">
                        {{ worker.is_local ? 'Локальная' : 'Удалённая' }} · Версия {{ worker.version ?? '—' }} ·
                        Последняя связь {{ worker.last_seen_at ? date(worker.last_seen_at) : '—' }}
                    </p>
                    <div v-if="issued?.id === worker.id && worker.status === 'pairing'" class="space-y-2 rounded-lg bg-teal-50 p-4 text-sm text-teal-950" role="status">
                        <p>В мастере укажите <strong class="wrap-anywhere">{{ issued.url }}</strong> и введите одноразовый код</p>
                        <code class="block select-all wrap-anywhere font-semibold">{{ issued.code }}</code>
                        <p>Действует до {{ date(issued.expires_at) }} ({{ timezone }}). После ухода со страницы код скрывается.</p>
                    </div>
                    <form v-if="editing === worker.id" class="flex flex-wrap items-end gap-2" @submit.prevent="save">
                        <Field label="Название точки" :error="rename.errors.name" class="grow">
                            <input v-model.trim="rename.name" required maxlength="100" @keydown.esc="editing = undefined" />
                        </Field>
                        <Button :disabled="rename.processing || !rename.name">Сохранить</Button>
                        <Button type="button" variant="ghost" :disabled="rename.processing" @click="editing = undefined">Отмена</Button>
                    </form>
                    <div v-else class="flex flex-wrap items-center gap-2">
                        <Button size="sm" variant="outline" :disabled="rename.processing" @click="edit(worker)"><Pencil /> Переименовать</Button>
                        <Button v-if="!worker.is_local && ['pairing', 'expired', 'revoked'].includes(worker.status)" size="sm" variant="outline" :disabled="busy || !externalUrl" @click="issue(worker)">
                            <KeyRound /> Новый код
                        </Button>
                        <Button v-if="!worker.is_local && worker.status !== 'revoked'" variant="ghost" size="sm" class="text-red-700" @click="revoke(worker)">Отозвать доступ</Button>
                    </div>
                </article>
            </section>
            <form class="panel grid gap-4 p-6 text-sm" @submit.prevent="issue()">
                <h2>Удалённая точка</h2>
                <p v-if="!externalUrl">Для подключения укажите внешний HTTPS-адрес в <Link href="/settings" class="text-link">настройках</Link> и включите профиль proxy.</p>
                <template v-else>
                    <Field label="Название"><input v-model.trim="name" required maxlength="100" placeholder="Например, Алматы" /></Field>
                    <Button :disabled="busy || !name"><Plus /> Создать и получить код</Button>
                    <p>На отдельном хосте сохраните <a class="text-link" href="https://raw.githubusercontent.com/exians/farcheck/master/compose.worker.yaml" target="_blank" rel="noopener noreferrer">файл точки</a> как <code>compose.yaml</code> в пустом каталоге. Там выполните по очереди</p>
                    <code class="rounded-lg bg-slate-100 p-3 text-xs select-all">docker compose run --rm worker pair</code>
                    <code class="rounded-lg bg-slate-100 p-3 text-xs select-all">docker compose up -d</code>
                    <p class="text-slate-600">Разрешите точку в настройках проекта и выберите её у нужных сайтов.</p>
                </template>
            </form>
        </div>
    </Panel>
</template>
