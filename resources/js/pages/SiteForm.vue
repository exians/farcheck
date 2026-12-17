<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Globe, ShieldCheck, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Panel from '@/components/Panel.vue';
import Field from '@/components/Field.vue';
import WorkerList from '@/components/WorkerList.vue';
import { Button } from '@/components/ui/button';
import type { Project, Site, Worker } from '@/types';

const props = defineProps<{ project: Project; workers: Worker[]; site: Site | null }>();
const back = '/projects/' + props.project.id;
const path = back + '/sites';
const http = props.site?.monitors.find(rule => rule.type === 'http');
const tls = props.site?.monitors.find(rule => rule.type === 'tls');
const form = useForm({
    name: props.site?.name ?? '',
    url: props.site?.url ?? '',
    workers: (props.site?.workers ?? props.workers).map(w => w.id),
    paused: props.site?.paused ?? false,
    http_interval: http?.interval_seconds ?? 60,
    http_timeout: http?.timeout_seconds ?? 10,
    tls_enabled: tls?.enabled ?? true,
    tls_interval: tls?.interval_seconds ?? 3600,
    tls_timeout: tls?.timeout_seconds ?? 10,
});
const secure = computed(() => /^https:\/\//i.test(form.url));

function save() {
    if (!form.tls_enabled) {
        form.tls_interval = tls?.interval_seconds ?? 3600;
        form.tls_timeout = tls?.timeout_seconds ?? 10;
    }
    if (props.site) form.put(path + '/' + props.site.id);
    else form.post(path);
}
function remove() {
    if (props.site && window.confirm('Удалить «' + props.site.name + '» из мониторинга?')) {
        router.delete(path + '/' + props.site.id);
    }
}
</script>

<template>
    <Panel :title="site ? 'Настройки сайта' : 'Новый сайт'">
        <template #back><Link :href="back" class="text-link mb-4"><ArrowLeft /> {{ project.name }}</Link></template>
        <form class="grid gap-6" @submit.prevent="save">
            <div class="grid items-start gap-6 md:grid-cols-2">
                <section class="panel grid gap-5 p-6">
                    <Field label="Название" :error="form.errors.name">
                        <input v-model.trim="form.name" required maxlength="120" placeholder="Магазин" />
                    </Field>
                    <Field label="Адрес сайта" :error="form.errors.url" hint="Публичный HTTP или HTTPS URL. Не добавляйте пароли и токены.">
                        <input v-model.trim="form.url" type="url" required maxlength="2048" placeholder="https://example.org/health" />
                    </Field>
                    <WorkerList :workers="workers" v-model="form.workers" :error="form.errors.workers" />
                    <label class="check border-t pt-5"><input type="checkbox" v-model="form.paused" /> Приостановить все проверки сайта</label>
                </section>
                <section class="panel grid gap-5 p-6">
                    <h2 class="flex items-center gap-2"><Globe class="size-5 text-teal-700" /> Доступность</h2>
                    <div class="form-pair">
                        <Field label="Интервал, с" :error="form.errors.http_interval">
                            <input type="number" required min="15" max="86400" v-model.number="form.http_interval" />
                        </Field>
                        <Field label="Таймаут, с" :error="form.errors.http_timeout">
                            <input type="number" required min="1" max="60" v-model.number="form.http_timeout" />
                        </Field>
                    </div>
                    <h2 class="flex items-center gap-2 border-t pt-5"><ShieldCheck class="size-5 text-teal-700" /> Сертификат</h2>
                    <p v-if="!secure" class="text-sm text-slate-500">Контроль сертификата включается для адресов HTTPS.</p>
                    <template v-else>
                        <label class="check"><input type="checkbox" v-model="form.tls_enabled" /> Следить за сертификатом сайта</label>
                        <div v-if="form.tls_enabled" class="form-pair">
                            <Field label="Интервал TLS, с" :error="form.errors.tls_interval">
                                <input type="number" required min="15" max="86400" v-model.number="form.tls_interval" />
                            </Field>
                            <Field label="Таймаут TLS, с" :error="form.errors.tls_timeout">
                                <input type="number" required min="1" max="60" v-model.number="form.tls_timeout" />
                            </Field>
                        </div>
                        <p v-else class="text-sm text-slate-500">При HTTPS-запросе по-прежнему проверяется доверие к сертификату.</p>
                    </template>
                </section>
            </div>
            <p v-if="form.hasErrors" role="alert" class="text-sm text-red-700">{{ Object.values(form.errors)[0] }}</p>
            <div class="flex flex-wrap gap-3">
                <Button :disabled="form.processing">{{ site ? 'Сохранить' : 'Добавить сайт' }}</Button>
                <Button as-child variant="outline"><Link :href="back">Отмена</Link></Button>
                <Button v-if="site" type="button" variant="ghost" class="ml-auto text-red-700" @click="remove"><Trash2 /> Удалить сайт</Button>
            </div>
        </form>
    </Panel>
</template>
