<script setup>
import { computed } from 'vue';
import { useI18n } from '../i18n';
import { formatDate } from '../utils/dates';
import { eppCode } from '../utils/epp';

const props = defineProps({
    data: { type: Object, required: true },
    format: { type: String, default: 'summary' },
});

const { t, locale } = useI18n();

const fields = computed(() => [
    ['registrar', props.data.registrar],
    ['owner', props.data.owner],
    ['created_at', props.data.created_at && formatDate(props.data.created_at, locale.value)],
    ['updated_at', props.data.updated_at && formatDate(props.data.updated_at, locale.value)],
    ['expires_at', props.data.expires_at && formatDate(props.data.expires_at, locale.value)],
    ['whois_server', props.data.whois_server && `${props.data.source ?? 'whois'} · ${props.data.whois_server}`],
    ['dnssec', props.data.dnssec],
].filter(([, value]) => value));
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <dl class="rounded-2xl bg-surface p-3">
            <div v-for="[key, value] in fields" :key="key" class="flex gap-3 px-2 py-1.5">
                <dt class="w-28 shrink-0 text-sm text-muted">{{ t(`fields.${key}`) }}</dt>
                <dd class="min-w-0 break-words text-sm font-semibold">{{ value }}</dd>
            </div>
        </dl>
        <div class="space-y-4">
            <div v-if="data.states?.length">
                <p class="text-sm text-muted">{{ t('fields.states') }}</p>
                <p class="mt-2 flex flex-wrap gap-1.5" dir="ltr">
                    <span v-for="state in data.states" :key="state" class="pill bg-fill text-ink-2">{{ eppCode(state) ?? state }}</span>
                </p>
            </div>
            <div v-if="format === 'full' && data.name_servers?.length">
                <p class="text-sm text-muted">{{ t('fields.name_servers') }}</p>
                <ul class="mt-2 space-y-1 font-mono text-xs lowercase" dir="ltr">
                    <li v-for="ns in data.name_servers" :key="ns">{{ ns }}</li>
                </ul>
            </div>
        </div>
        <pre v-if="format === 'full' && data.raw" class="code-block md:col-span-2 max-h-60 overflow-y-auto whitespace-pre-wrap break-all" dir="ltr">{{ data.raw }}</pre>
    </div>
</template>
