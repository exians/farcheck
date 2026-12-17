<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
defineProps<{ title: string; subtitle: string }>();
</script>

<template>
    <Head :title="title" />
    <main class="grid min-h-dvh place-items-center px-4 py-10">
        <div class="w-full max-w-xl">
            <div class="mb-6 flex items-center gap-3 text-xl font-semibold tracking-tight">
                <img src="/favicon.svg" alt="" class="size-9" /> Farcheck
            </div>
            <section class="panel p-6 sm:p-9">
                <h1>{{ title }}</h1>
                <p class="mt-2 mb-6 text-sm leading-6 text-slate-600">{{ subtitle }}</p>
                <slot />
            </section>
        </div>
    </main>
</template>
