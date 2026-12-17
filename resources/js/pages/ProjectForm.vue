<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Trash2 } from '@lucide/vue';
import { reactive } from 'vue';
import Panel from '@/components/Panel.vue';
import Field from '@/components/Field.vue';
import WorkerList from '@/components/WorkerList.vue';
import { Button } from '@/components/ui/button';
import type { Account, Project, Role, Worker } from '@/types';

const props = defineProps<{
    project: (Project & { workers: Worker[]; members: { id: number; pivot: { role: Role } }[] }) | null;
    people: (Account & { email: string })[];
    workers: Worker[];
}>();
const selectable = props.people.filter(person => !person.is_admin);
const roles = reactive<Record<number, Role | ''>>({});
for (const person of selectable) {
    roles[person.id] = props.project?.members.find(member => member.id === person.id)?.pivot.role ?? '';
}
const form = useForm({
    name: props.project?.name ?? '',
    workers: (props.project?.workers ?? props.workers.filter(w => w.is_local)).map(w => w.id),
    members: [] as { id: number; role: Role }[],
    unassign: false,
});
const back = props.project ? '/projects/' + props.project.id : '/projects';

function save() {
    form.unassign = props.project?.workers.some(worker => !form.workers.includes(worker.id)) ?? false;
    if (form.unassign && !window.confirm('Снять исключённые точки со всех сайтов проекта? Без назначенных точек проверки остановятся.')) return;
    form.members = selectable.flatMap(({ id }) => {
        const role = roles[id];
        return role ? [{ id, role }] : [];
    });
    if (props.project) form.put(back);
    else form.post('/projects');
}
function remove() {
    if (props.project && window.confirm('Удалить проект «' + props.project.name + '» со всеми его сайтами?')) {
        router.delete(back);
    }
}
</script>

<template>
    <Panel :title="project ? 'Настройки проекта' : 'Новый проект'">
        <template #back><Link :href="back" class="text-link mb-4"><ArrowLeft /> Назад</Link></template>
        <form class="grid gap-6" @submit.prevent="save">
            <div class="grid items-start gap-6 md:grid-cols-2">
                <section class="panel grid gap-6 p-6">
                    <Field label="Название проекта" :error="form.errors.name">
                        <input v-model.trim="form.name" maxlength="120" required placeholder="Например, Интернет-магазин" />
                    </Field>
                    <WorkerList :workers="workers" v-model="form.workers" :error="form.errors.workers" />
                </section>
                <section class="panel p-6">
                    <h2>Участники</h2>
                    <p class="mt-2 mb-4 text-sm text-slate-600">Администраторы видят все проекты. Редакторы управляют сайтами, наблюдатели могут только смотреть.</p>
                    <Link v-if="!selectable.length" href="/users" class="text-link">Добавить пользователя</Link>
                    <label v-for="person in selectable" :key="person.id" class="flex flex-wrap items-center justify-between gap-3 border-t py-3 text-sm">
                        <span class="min-w-0 wrap-anywhere">{{ person.name }}<span class="block text-slate-500">{{ person.email }}</span></span>
                        <select v-model="roles[person.id]" class="max-w-44">
                            <option value="">Без доступа</option>
                            <option value="editor">Редактор</option>
                            <option value="viewer">Наблюдатель</option>
                        </select>
                    </label>
                </section>
            </div>
            <p v-if="form.hasErrors" class="text-sm text-red-700" role="alert">{{ Object.values(form.errors)[0] }}</p>
            <div class="flex flex-wrap items-center gap-3">
                <Button :disabled="form.processing">{{ project ? 'Сохранить' : 'Создать проект' }}</Button>
                <Button as-child variant="outline"><Link :href="back">Отмена</Link></Button>
                <Button v-if="project" type="button" class="ml-auto text-red-700" variant="ghost" @click="remove"><Trash2 /> Удалить проект</Button>
            </div>
        </form>
    </Panel>
</template>
