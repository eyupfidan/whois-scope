<script setup>
// Shared loading skeleton / error line for the live-check panels.
defineProps({
    loading: { type: Boolean, default: false },
    error: { type: String, default: null },
    rows: { type: Number, default: 3 },
});
</script>

<template>
    <div v-if="loading" class="space-y-2.5" aria-busy="true">
        <div v-for="n in rows" :key="n" class="skeleton h-6" :style="{ width: `${90 - n * 12}%` }" />
    </div>
    <p v-else-if="error" class="text-bad-text">{{ error }}</p>
</template>
