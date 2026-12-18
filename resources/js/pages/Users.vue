<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { nextTick, ref } from 'vue';
import Panel from '@/components/Panel.vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';
import type { Account } from '@/types';

type User = Account & { email: string };
defineProps<{ users: User[]; errors: { user?: string } }>();
const editing = ref<User>();
const nameInput = ref<HTMLInputElement>();
const form = useForm({ name: '', email: '', password: '', is_admin: false });

function edit(user?: User) {
    editing.value = user;
    form.clearErrors();
    form.name = user?.name ?? '';
    form.email = user?.email ?? '';
    form.password = '';
    form.is_admin = user?.is_admin ?? false;
    if (user) nextTick(() => nameInput.value?.focus());
}

function save() {
    const user = editing.value;
    const options = { onSuccess: () => edit() };
    form.transform(data => user ? {
        ...(user.name !== data.name && { name: data.name }),
        ...(user.email !== data.email && { email: data.email }),
        ...(user.is_admin !== data.is_admin && { is_admin: data.is_admin }),
        ...(data.password && { password: data.password }),
    } : data);
    if (!user) {
        form.post('/users', options);
        return;
    }
    if (user.is_admin !== form.is_admin) {
        const action = form.is_admin ? 'Назначить администратором' : 'Снять права администратора у';
        if (!window.confirm(action + ' «' + user.name + '»?')) return;
    }
    form.patch('/users/' + user.id, options);
}

function remove(user: User) {
    if (!window.confirm('Удалить пользователя «' + user.name + '»?')) return;
    router.delete('/users/' + user.id, {
        onSuccess: () => { if (editing.value?.id === user.id) edit(); },
    });
}
</script>

<template>
    <Panel title="Пользователи" subtitle="Роли редактора и наблюдателя назначаются отдельно в каждом проекте.">
        <div class="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
            <div class="panel divide-y">
                <p v-if="errors.user" role="alert" class="p-5 text-sm text-red-700">{{ errors.user }}</p>
                <div v-for="user in users" :key="user.id" class="flex flex-wrap items-center gap-3 p-5"
                    :class="{ 'bg-teal-50': editing?.id === user.id }">
                    <div class="mr-auto min-w-0 wrap-anywhere">
                        <p class="font-medium">{{ user.name }}</p>
                        <p class="text-sm text-slate-500">{{ user.email }}</p>
                        <p v-if="user.is_admin" class="mt-1 text-xs font-medium text-teal-700">Администратор установки</p>
                    </div>
                    <Button variant="outline" size="sm" :disabled="form.processing || editing?.id === user.id" @click="edit(user)">
                        <Pencil /> Изменить
                    </Button>
                    <Button variant="ghost" size="icon" class="text-red-700" :disabled="form.processing" :aria-label="'Удалить ' + user.name" @click="remove(user)"><Trash2 /></Button>
                </div>
            </div>
            <form class="panel grid gap-4 p-6" @submit.prevent="save">
                <h2 class="wrap-anywhere">{{ editing ? 'Изменить данные · ' + editing.name : 'Новый пользователь' }}</h2>
                <Field label="Имя" :error="form.errors.name"><input ref="nameInput" v-model.trim="form.name" required maxlength="100" /></Field>
                <Field label="Электронная почта" :error="form.errors.email"><input v-model.trim="form.email" type="email" required maxlength="254" /></Field>
                <Field :label="editing ? 'Новый пароль' : 'Пароль'" :error="form.errors.password"
                    :hint="editing ? 'От 12 символов. Оставьте пустым, чтобы сохранить текущий пароль.' : 'От 12 символов'">
                    <input v-model="form.password" type="password" autocomplete="new-password" :required="!editing" minlength="12" maxlength="72" />
                </Field>
                <label class="check"><input type="checkbox" v-model="form.is_admin" /> Администратор установки</label>
                <Button :disabled="form.processing">{{ editing ? 'Сохранить изменения' : 'Создать пользователя' }}</Button>
                <Button v-if="editing" type="button" variant="outline" :disabled="form.processing" @click="edit()">Отмена</Button>
            </form>
        </div>
    </Panel>
</template>
