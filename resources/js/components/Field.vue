<script setup lang="ts">
defineProps<{ label: string; error?: string; hint?: string }>();
</script>

<template>
    <label class="grid min-w-0 gap-2 text-sm font-medium text-slate-800">
        {{ label }}
        <slot />
        <span v-if="error" role="alert" class="text-xs font-normal text-red-700">{{ error }}</span>
        <span v-else-if="hint" class="text-xs font-normal text-slate-500">{{ hint }}</span>
    </label>
</template>
