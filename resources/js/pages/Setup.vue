<script setup lang="ts">
import { useForm, usePoll } from '@inertiajs/vue3';
import { ArrowRight, CircleCheck, Clock3 } from '@lucide/vue';
import AuthCard from '@/components/AuthCard.vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ heartbeat: boolean; timezones: string[] }>();
const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const form = useForm({
    name: '', email: '', password: '', password_confirmation: '',
    timezone: props.timezones.includes(zone) ? zone : 'UTC',
    location: '',
});
usePoll(10000, { only: ['heartbeat'] });
</script>

<template>
    <AuthCard title="Первая настройка" subtitle="Создайте учётную запись администратора и назовите точку мониторинга на этом сервере.">
        <div class="mb-6 flex flex-wrap items-center gap-2 rounded-lg p-3 text-sm"
            :class="heartbeat ? 'bg-teal-50 text-teal-800' : 'bg-amber-50 text-amber-900'" aria-live="polite">
            <CircleCheck v-if="heartbeat" class="size-4" /><Clock3 v-else class="size-4" />
            {{ heartbeat ? 'Службы готовы' : 'Ожидаем первое задание, до минуты' }}
            <a href="/readiness" class="ml-auto underline underline-offset-4" target="_blank">Подробнее</a>
        </div>
        <form class="grid gap-5" @submit.prevent="form.post('/setup')">
            <div class="form-pair">
                <Field label="Имя" :error="form.errors.name">
                    <input v-model.trim="form.name" autocomplete="name" required maxlength="100" />
                </Field>
                <Field label="Электронная почта" :error="form.errors.email">
                    <input v-model.trim="form.email" type="email" autocomplete="username" required />
                </Field>
            </div>
            <div class="form-pair">
                <Field label="Пароль" :error="form.errors.password" hint="От 12 символов">
                    <input v-model="form.password" required type="password" minlength="12" autocomplete="new-password" />
                </Field>
                <Field label="Повторите пароль">
                    <input v-model="form.password_confirmation" required type="password" autocomplete="new-password" />
                </Field>
            </div>
            <div class="form-pair border-t pt-5">
                <Field label="Локальная точка" :error="form.errors.location">
                    <input v-model.trim="form.location" placeholder="Например, Москва" required maxlength="100" />
                </Field>
                <Field label="Часовой пояс" :error="form.errors.timezone">
                    <select v-model="form.timezone"><option v-for="tz in timezones" :key="tz">{{ tz }}</option></select>
                </Field>
            </div>
            <Button type="submit" size="lg" class="mt-2" :disabled="form.processing || !heartbeat">Завершить настройку <ArrowRight /></Button>
        </form>
    </AuthCard>
</template>
