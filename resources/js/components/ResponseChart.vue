<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Reading, Worker } from '@/types';

const props = defineProps<{ history: Reading[]; workers: Worker[]; interval: number; timezone: string }>();
const colors = ['#0f766e', '#4f46e5', '#c2410c', '#0369a1', '#be185d', '#64748b'];
const selected = ref<number | null>(null);
const rows = computed(() => props.history.filter(r => r.type === 'http').reverse());
const first = computed(() => rows.value[0]?.scheduled ?? 0);
const last = computed(() => rows.value.at(-1)?.scheduled ?? 0);
const peak = computed(() => Math.max(1, ...rows.value.map(r => duration(r) ?? 0)));
const series = computed(() => props.workers.map((worker, index) => {
    let previous: Reading | undefined;
    const points = [];
    let path = '';
    for (const row of rows.value) {
        if (row.worker_id !== worker.id) continue;
        const ms = duration(row);
        if (ms === null) {
            previous = undefined;
            continue;
        }
        const x = first.value === last.value ? 400 : 8 + 784 * (row.scheduled - first.value) / (last.value - first.value);
        const y = 150 - 140 * ms / peak.value;
        const connect = previous && row.revision === previous.revision && row.scheduled - previous.scheduled < 2 * props.interval;
        path += (connect ? 'L' : 'M') + x + ' ' + y;
        points.push({ x, y, id: row.id, title: worker.name + ' · ' + format(row.time) + ' · ' + ms + ' мс' });
        previous = row;
    }
    return { worker, path, points, color: colors[index % colors.length] };
}));

function duration(row: Reading) {
    return row.status === 'missing' || row.status === 'pending' ? null : row.duration_ms;
}
function format(time: number) {
    return new Date(time * 1000).toLocaleString('ru-RU', { timeZone: props.timezone });
}
</script>

<template>
    <figure v-if="rows.length" class="border-t px-5 py-4 text-xs text-slate-600">
        <figcaption class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <span class="text-sm font-medium text-slate-900">Время отклика, мс</span>
            <span class="flex flex-wrap gap-3">
                <button v-for="line in series" :key="line.worker.id" type="button"
                    :aria-pressed="selected === line.worker.id" class="flex items-center gap-1.5 wrap-anywhere hover:underline"
                    :class="{ 'opacity-50': selected && selected !== line.worker.id }"
                    @click="selected = selected === line.worker.id ? null : line.worker.id">
                    <span class="size-2.5 shrink-0 rounded-full" :style="{ background: line.color }" />{{ line.worker.name }}
                </button>
            </span>
        </figcaption>
        <div v-if="series.some(s => s.points.length)" class="overflow-x-auto">
            <div class="grid min-w-112 grid-cols-[auto_1fr] gap-x-3 tabular-nums">
                <div class="flex flex-col justify-between py-1 text-right">
                    <span>{{ peak }}</span><span>{{ peak / 2 }}</span><span>0</span>
                </div>
                <svg viewBox="0 0 800 160" preserveAspectRatio="none" role="img" aria-label="Длительность HTTP-проверок по точкам" class="h-40 w-full">
                    <path d="M0 10H800 M0 80H800 M0 150H800" stroke="#e2e8f0" fill="none" />
                    <g v-for="line in series" :key="line.worker.id" v-show="!selected || selected === line.worker.id">
                        <path :d="line.path" :stroke="line.color" stroke-width="2" vector-effect="non-scaling-stroke" fill="none" />
                        <circle v-for="point in line.points" :key="point.id" :cx="point.x" :cy="point.y" r="3.5" :fill="line.color" stroke="white">
                            <title>{{ point.title }}</title>
                        </circle>
                    </g>
                </svg>
                <div class="col-start-2 flex justify-between">
                    <span>{{ format(first) }}</span><span v-if="first !== last">{{ format(last) }}</span>
                </div>
            </div>
        </div>
        <p v-else>Пока нет измерений времени отклика.</p>
    </figure>
</template>
