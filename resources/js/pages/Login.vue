<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import AuthCard from '@/components/AuthCard.vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';

const form = useForm({ email: '', password: '' });
</script>

<template>
    <AuthCard title="Вход в панель" subtitle="Используйте почту и пароль своей учётной записи.">
        <form class="grid gap-5" @submit.prevent="form.post('/login', { onFinish: () => form.reset('password') })">
            <Field label="Электронная почта" :error="form.errors.email">
                <input v-model.trim="form.email" type="email" autocomplete="username" required />
            </Field>
            <Field label="Пароль" :error="form.errors.password">
                <input v-model="form.password" type="password" autocomplete="current-password" required />
            </Field>
            <Button type="submit" size="lg" :disabled="form.processing">Войти <ArrowRight /></Button>
        </form>
    </AuthCard>
</template>
