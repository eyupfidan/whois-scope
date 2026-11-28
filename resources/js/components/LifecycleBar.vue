<script setup>
import { computed } from 'vue';
import { useI18n } from '../i18n';
import { formatDate, daysBetween } from '../utils/dates';

const props = defineProps({
    createdAt: { type: String, default: null },
    updatedAt: { type: String, default: null },
    expiresAt: { type: String, default: null },
});

const { t, locale } = useI18n();
const now = new Date().toISOString();

const progress = computed(() => {
    if (! props.createdAt || ! props.expiresAt) {
        return null;
    }

    const start = new Date(props.createdAt).getTime();
    const total = new Date(props.expiresAt).getTime() - start;

    if (! (total > 0)) {
        return null;
    }

    return Math.min(100, Math.max(0, ((Date.now() - start) / total) * 100));
});

const age = computed(() => {
    if (! props.createdAt) {
        return null;
    }

    const days = daysBetween(props.createdAt, now);
    const years = Math.floor(days / 365.25);
    const rest = Math.floor(days - years * 365.25);

    if (years === 0) {
        return t('result.days', { count: days });
    }

    return rest > 0 ? t('result.yearsDays', { years, days: rest }) : t('result.years', { count: years });
});

const remaining = computed(() => (props.expiresAt ? daysBetween(now, props.expiresAt) : null));

const tone = computed(() => {
    if (remaining.value === null) return { text: 'text-ink', bar: 'bg-ink', tint: '' };
    if (remaining.value < 0) return { text: 'text-bad-text', bar: 'bg-bad', tint: 'bg-bad-tint text-bad-text' };
    if (remaining.value <= 30) return { text: 'text-action-text', bar: 'bg-action', tint: 'bg-action-tint text-action-text' };
    if (remaining.value <= 90) return { text: 'text-warn-text', bar: 'bg-warn', tint: 'bg-warn-tint text-warn-text' };
    return { text: 'text-ok-text', bar: 'bg-ok', tint: 'bg-ok-tint text-ok-text' };
});
</script>

<template>
    <div v-if="createdAt || expiresAt">
        <div class="grid grid-cols-2 gap-3">
            <div v-if="age" class="rounded-2xl bg-surface p-4">
                <p class="text-sm text-muted">{{ t('result.age') }}</p>
                <p class="mt-1 font-display text-2xl sm:text-3xl font-extrabold">{{ age }}</p>
            </div>
            <div v-if="remaining !== null" class="rounded-2xl p-4" :class="tone.tint || 'bg-surface'">
                <p class="text-sm opacity-80">{{ remaining < 0 ? t('result.expiredAgo') : t('result.expiresIn') }}</p>
                <p class="mt-1 font-display text-2xl sm:text-3xl font-extrabold" :class="tone.text">
                    {{ t('result.days', { count: Math.abs(remaining).toLocaleString() }) }}
                </p>
            </div>
        </div>

        <div v-if="progress !== null" class="mt-6" aria-hidden="true">
            <div class="relative h-3 rounded-full bg-fill shadow-[inset_0_1px_0_var(--color-line)]">
                <div class="animate-grow absolute inset-y-0 start-0 rounded-full" :class="tone.bar" :style="{ width: `${progress}%` }" />
                <span
                    class="absolute top-1/2 h-5 w-5 -translate-y-1/2 -translate-x-1/2 rtl:translate-x-1/2 rounded-full border-[3px] border-white shadow-[0_2px_0_var(--color-line-strong)] animate-pop [animation-delay:700ms]"
                    :class="tone.bar"
                    :style="{ insetInlineStart: `${progress}%` }"
                />
            </div>
        </div>

        <dl class="mt-4 grid grid-cols-3 gap-2 text-sm">
            <div>
                <dt class="text-subtle">{{ t('fields.created_at') }}</dt>
                <dd class="mt-0.5 font-semibold">{{ formatDate(createdAt, locale) }}</dd>
            </div>
            <div class="text-center">
                <dt class="text-subtle">{{ t('fields.updated_at') }}</dt>
                <dd class="mt-0.5 font-semibold">{{ formatDate(updatedAt, locale) }}</dd>
            </div>
            <div class="text-end">
                <dt class="text-subtle">{{ t('fields.expires_at') }}</dt>
                <dd class="mt-0.5 font-semibold" :class="tone.text">{{ formatDate(expiresAt, locale) }}</dd>
            </div>
        </dl>
        <p v-if="remaining !== null && remaining >= 0 && remaining <= 30" class="mt-3 pill bg-action-tint text-action-text">{{ t('result.expiringSoon') }}</p>
    </div>
    <p v-else class="text-muted">{{ t('result.noDates') }}</p>
</template>
