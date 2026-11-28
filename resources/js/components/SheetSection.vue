<script setup>
import AppIcon from './AppIcon.vue';

defineProps({
    index: { type: Number, default: 0 },
    title: { type: String, required: true },
    icon: { type: String, default: 'file' },
    tint: { type: String, default: 'bg-fill text-ink-2' },
});
</script>

<template>
    <section v-reveal="index" class="tile p-5 sm:p-6">
        <header class="flex items-center justify-between gap-4">
            <h2 class="flex items-center gap-3 font-display text-lg font-bold">
                <span class="icon-chip" :class="tint"><AppIcon :name="icon" :size="18" :stroke="2" /></span>
                {{ title }}
            </h2>
            <slot name="aside" />
        </header>
        <div class="mt-5">
            <slot />
        </div>
    </section>
</template>
