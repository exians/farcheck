<script setup lang="ts">
import { Activity } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    response: (number | null)[];
    updated: number;
    hours: number;
    timezone: string;
}>();
defineEmits<{ change: [hours: number] }>();
const cursor = ref<number | null>(null);
const step = computed(() => {
    const peak = Math.max(...props.response.map(ms => ms ?? 0));
    const unit = Math.pow(10, Math.floor(Math.log10(Math.max(1, peak / 4))));
    return Math.max(1, Math.ceil(peak / 4 / unit) * unit);
});
const clock = computed(() => new Intl.DateTimeFormat('ru-RU', {
    timeZone: props.timezone, hour: '2-digit', minute: '2-digit',
}));
function time(index: number) {
    return clock.value.format((props.updated - (props.response.length - 1 - index) * props.hours * 60) * 1000);
}
const x = (index: number) => 100 * (index + 1) / props.response.length;
const y = (ms: number) => 100 - 25 * ms / step.value;
const segments = computed(() => {
    const lines: { first: number; last: number; path: string }[] = [];
    props.response.forEach((ms, index) => {
        if (ms === null) return;
        const last = lines.at(-1);
        const point = x(index) + ' ' + y(ms);
        if (last && last.last === index - 1) {
            last.path += ' L' + point;
            last.last = index;
        } else {
            lines.push({ first: index, last: index, path: 'M' + point });
        }
    });
    return lines;
});
function point(event: PointerEvent) {
    const bounds = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const ratio = Math.max(0, Math.min(1, (event.clientX - bounds.left) / bounds.width));
    cursor.value = Math.max(0, Math.round(ratio * props.response.length) - 1);
}
</script>

<template>
    <section class="panel flex flex-col p-5 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="flex items-center gap-2"><Activity class="size-5 text-teal-700" /> Среднее время отклика</h2>
            <div class="flex rounded-lg bg-slate-100 p-1 text-xs font-medium">
                <button v-for="period in [1, 6, 24]" :key="period" :aria-pressed="period === hours"
                    class="rounded-md px-3 py-1.5 transition" @click="$emit('change', period)"
                    :class="period === hours ? 'bg-white text-teal-800 shadow-sm' : 'text-slate-600 hover:text-slate-950'">
                    {{ period }} ч
                </button>
            </div>
        </div>
        <div v-if="segments.length" class="mt-7 mr-4 mb-6 ml-12 text-xs text-slate-500 tabular-nums">
            <div class="relative h-44 focus-visible:outline-teal-600" tabindex="0" role="slider" aria-label="Среднее время отклика HTTP"
                :aria-valuemin="0" :aria-valuemax="response.length - 1" :aria-valuenow="cursor ?? response.length - 1"
                :aria-valuetext="cursor === null ? undefined : time(cursor) + ' · ' + (response[cursor] === null ? 'Нет данных' : response[cursor] + ' мс')"
                @pointermove="point" @pointerdown="point" @pointerleave="cursor = null"
                @focus="cursor ??= response.length - 1" @blur="cursor = null"
                @keydown.left.prevent="cursor = Math.max(0, (cursor ?? response.length - 1) - 1)"
                @keydown.right.prevent="cursor = Math.min(response.length - 1, (cursor ?? 0) + 1)">
                <div v-for="tick in [0, 1, 2, 3, 4]" :key="tick" class="absolute w-full border-t border-dashed border-slate-200"
                    :style="{ bottom: tick * 25 + '%' }">
                    <span class="absolute right-full -translate-y-1/2 pr-3 whitespace-nowrap">{{ tick * step }}{{ tick === 4 ? ' мс' : '' }}</span>
                </div>
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute size-full overflow-visible" aria-hidden="true">
                    <defs>
                        <linearGradient id="latency" x1="0" y1="0" x2="0" y2="1" gradientUnits="objectBoundingBox">
                            <stop stop-color="#14b8a6" stop-opacity=".23" />
                            <stop offset="1" stop-color="#14b8a6" stop-opacity=".015" />
                        </linearGradient>
                    </defs>
                    <g v-for="line in segments" :key="line.first">
                        <path :d="line.path + ' V100 H' + x(line.first) + ' Z'" fill="url(#latency)" />
                        <path :d="line.path" fill="none" stroke="#0d9488" stroke-width="2.5" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                    </g>
                </svg>
                <template v-for="(ms, index) in response" :key="index">
                    <span v-if="ms !== null && (cursor === index || response[index + 1] == null)"
                        class="absolute size-2.5 -translate-1/2 rounded-full border-2 border-white bg-teal-600 ring-2 ring-teal-500/20"
                        :style="{ left: x(index) + '%', top: y(ms) + '%' }" />
                </template>
                <span v-for="tick in [0, 1, 2, 3, 4]" :key="'label' + tick"
                    class="absolute top-full mt-3 -translate-x-1/2" :class="{ 'hidden sm:block': tick % 2 }"
                    :style="{ left: tick * 25 + '%' }">{{ time(response.length * tick / 4 - 1) }}</span>
                <div v-if="cursor !== null" :style="{ left: x(cursor) + '%' }" class="pointer-events-none absolute h-full border-l border-teal-700/40">
                    <span class="absolute -top-3 rounded-md bg-slate-900 px-3 py-2 whitespace-nowrap text-white shadow"
                        :class="cursor > response.length / 2 ? 'right-1' : 'left-1'">
                        {{ time(cursor) }} · {{ response[cursor] === null ? 'Нет данных' : response[cursor] + ' мс' }}
                    </span>
                </div>
            </div>
        </div>
        <div v-else class="grid min-h-56 flex-1 place-content-center justify-items-center gap-3 text-center text-sm text-slate-500">
            <Activity class="size-8 text-slate-300" /> За этот период нет HTTP-ответов
        </div>
    </section>
</template>
