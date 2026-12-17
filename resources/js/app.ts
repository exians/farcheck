import { createInertiaApp } from '@inertiajs/vue3';

void createInertiaApp({
    title: (title) => title ? `${title} · Farcheck` : 'Farcheck',
    progress: { color: '#0d9488' },
});
