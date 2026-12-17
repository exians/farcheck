<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import Panel from '@/components/Panel.vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    settings: { timezone: string; external_url: string | null };
    timezones: string[]; location: string; proxy: boolean;
}>();
const form = useForm({ ...props.settings, location: props.location });
</script>

<template>
    <Panel title="Настройки" subtitle="Общие параметры установки и локальной точки.">
        <div class="grid items-start gap-6 md:grid-cols-[2fr_1fr]">
            <form class="panel grid gap-5 p-6" @submit.prevent="form.put('/settings')">
                <Field label="Внешний HTTPS-адрес" :error="form.errors.external_url" hint="Можно оставить пустым для локальной работы.">
                    <input v-model.trim="form.external_url" placeholder="https://status.example.org" type="url" />
                </Field>
                <div class="form-pair">
                    <Field label="Локальная точка" :error="form.errors.location">
                        <input v-model.trim="form.location" maxlength="100" required />
                    </Field>
                    <Field label="Часовой пояс" :error="form.errors.timezone">
                        <select v-model="form.timezone"><option v-for="tz in timezones" :key="tz">{{ tz }}</option></select>
                    </Field>
                </div>
                <Button class="justify-self-start" :disabled="form.processing">Сохранить</Button>
            </form>
            <div class="panel grid gap-4 p-6 text-sm">
                <h2>Службы</h2>
                <a v-if="!proxy" class="text-link" href="/readiness" target="_blank">Состояние системы <ExternalLink /></a>
                <a class="text-link" href="/horizon" target="_blank">Очереди Horizon <ExternalLink /></a>
            </div>
        </div>
    </Panel>
</template>
