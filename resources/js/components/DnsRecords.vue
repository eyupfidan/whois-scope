<script setup>
import { ref, computed, watch } from 'vue';
import { lookupDns } from '../api/whois';
import { useI18n } from '../i18n';
import { useApiError } from '../composables/useApiError';
import { relativeTime } from '../utils/dates';

const props = defineProps({
    domain: { type: String, required: true },
});

const { t, locale } = useI18n();
const { resolve } = useApiError();
const loading = ref(false);
const data = ref(null);
const error = ref(null);
const order = ['A', 'AAAA', 'CNAME', 'MX', 'NS', 'TXT', 'CAA', 'SOA'];
const typeTint = {
    A: 'bg-blue-tint text-blue-text',
    AAAA: 'bg-blue-tint text-blue-text',
    CNAME: 'bg-violet-tint text-violet-text',
    MX: 'bg-action-tint text-action-text',
    NS: 'bg-ok-tint text-ok-text',
    TXT: 'bg-fill text-ink-2',
    CAA: 'bg-warn-tint text-warn-text',
    SOA: 'bg-fill text-ink-2',
};

const rows = computed(() => {
    if (! data.value) {
        return [];
    }

    return order.flatMap((type) => (data.value.records[type] ?? []).map((record, i) => ({ type, first: i === 0, ...record })))
        .sort((a, b) => (a.type === 'MX' && b.type === 'MX' ? a.priority - b.priority : 0));
});

async function load() {
    loading.value = true;
    error.value = null;
    data.value = null;

    try {
        data.value = (await lookupDns(props.domain)).data;
    } catch (err) {
        error.value = resolve(err);
    } finally {
        loading.value = false;
    }
}

watch(() => props.domain, load, { immediate: true });
</script>

<template>
    <div>
        <div v-if="loading" class="space-y-2.5">
            <div v-for="n in 4" :key="n" class="flex gap-3">
                <div class="skeleton h-6 w-14" />
                <div class="skeleton h-6 flex-1" />
            </div>
        </div>
        <p v-else-if="error" class="text-bad-text">{{ t('dns.failed') }} <span class="text-muted">{{ error }}</span></p>
        <p v-else-if="! rows.length" class="text-muted">{{ t('dns.empty') }}</p>
        <div v-else class="overflow-x-auto">
            <table class="w-full text-sm" dir="ltr">
                <tbody>
                    <tr
                        v-for="(row, i) in rows"
                        :key="`${row.type}-${i}`"
                        class="align-top"
                        :class="{ 'border-t border-line': row.first && i > 0 }"
                    >
                        <th scope="row" class="w-20 py-2 pe-3 text-start">
                            <span v-if="row.first" class="pill" :class="typeTint[row.type]">{{ row.type }}</span>
                        </th>
                        <td class="w-8 py-2 pe-2 text-end font-mono text-xs text-subtle pt-2.5">{{ row.type === 'MX' ? row.priority : '' }}</td>
                        <td class="py-2 pe-3 font-mono text-[13px] break-all pt-2.5">
                            {{ row.value }}
                            <span v-if="row.type === 'SOA'" class="text-subtle"> · {{ row.rname }} · serial {{ row.serial }}</span>
                        </td>
                        <td class="w-16 py-2 text-end font-mono text-xs text-subtle whitespace-nowrap pt-2.5" :title="t('dns.ttl')">{{ row.ttl }}s</td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-4 text-xs text-subtle">{{ t('dns.resolved', { time: relativeTime(data.resolved_at, locale) }) }}</p>
        </div>
    </div>
</template>
