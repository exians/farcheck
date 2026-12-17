<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import Panel from '@/components/Panel.vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';

type User = { id: number; name: string; email: string; is_admin: boolean };
defineProps<{ users: User[]; errors: { user?: string } }>();
const form = useForm({ name: '', email: '', password: '', is_admin: false });

function change(user: User, remove = false) {
    const action = remove ? 'Удалить пользователя' : user.is_admin ? 'Снять права администратора у' : 'Назначить администратором';
    if (!window.confirm(action + ' «' + user.name + '»?')) return;
    const url = '/users/' + user.id;
    if (remove) router.delete(url);
    else router.patch(url, { is_admin: !user.is_admin });
}
</script>

<template>
    <Panel title="Пользователи" subtitle="Роли редактора и наблюдателя назначаются отдельно в каждом проекте.">
        <div class="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
            <div class="panel divide-y">
                <p v-if="errors.user" role="alert" class="p-5 text-sm text-red-700">{{ errors.user }}</p>
                <div v-for="user in users" :key="user.id" class="flex flex-wrap items-center gap-3 p-5">
                    <div class="mr-auto min-w-0 wrap-anywhere">
                        <p class="font-medium">{{ user.name }}</p>
                        <p class="text-sm text-slate-500">{{ user.email }}</p>
                    </div>
                    <Button variant="outline" size="sm" @click="change(user)">
                        {{ user.is_admin ? 'Снять права администратора' : 'Назначить администратором' }}
                    </Button>
                    <Button variant="ghost" size="icon" class="text-red-700" :aria-label="'Удалить ' + user.name" @click="change(user, true)"><Trash2 /></Button>
                </div>
            </div>
            <form class="panel grid gap-4 p-6" @submit.prevent="form.post('/users', { onSuccess: () => form.reset() })">
                <h2>Новый пользователь</h2>
                <Field label="Имя" :error="form.errors.name"><input v-model.trim="form.name" required maxlength="100" /></Field>
                <Field label="Электронная почта" :error="form.errors.email"><input v-model.trim="form.email" type="email" required /></Field>
                <Field label="Пароль" :error="form.errors.password" hint="От 12 символов"><input v-model="form.password" type="password" autocomplete="new-password" required minlength="12" /></Field>
                <label class="check"><input type="checkbox" v-model="form.is_admin" /> Администратор установки</label>
                <Button :disabled="form.processing">Создать пользователя</Button>
            </form>
        </div>
    </Panel>
</template>
