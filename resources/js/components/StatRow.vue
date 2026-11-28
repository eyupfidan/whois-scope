<script setup>
import AppIcon from './AppIcon.vue';

// One labelled line with an optional ok/warn/bad marker.
defineProps({
    label: { type: String, required: true },
    tone: { type: String, default: null }, // 'ok' | 'warn' | 'bad' | null
    mono: { type: Boolean, default: false },
});

const marker = {
    ok: { icon: 'check', class: 'bg-ok-tint text-ok-text' },
    warn: { icon: 'alert', class: 'bg-warn-tint text-warn-text' },
    bad: { icon: 'x', class: 'bg-bad-tint text-bad-text' },
};
</script>

<template>
    <div class="flex items-start gap-3 rounded-xl px-2 py-2 hover:bg-surface transition-colors">
        <span v-if="tone" class="icon-chip !h-6 !w-6 mt-0.5" :class="marker[tone].class">
            <AppIcon :name="marker[tone].icon" :size="13" :stroke="2.5" />
        </span>
        <span v-else class="w-6 shrink-0" />
        <span class="w-32 shrink-0 pt-0.5 text-sm text-muted">{{ label }}</span>
        <span class="min-w-0 flex-1 break-words font-semibold" :class="{ 'font-mono text-[13px] font-medium pt-0.5': mono }">
            <slot />
        </span>
    </div>
</template>
