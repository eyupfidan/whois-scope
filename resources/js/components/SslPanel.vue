<script setup>
import { computed, toRef } from 'vue';
import CheckState from './CheckState.vue';
import StatRow from './StatRow.vue';
import { useCheck } from '../composables/useCheck';
import { useI18n } from '../i18n';
import { formatDate } from '../utils/dates';

const props = defineProps({ domain: { type: String, required: true } });
const { t, locale } = useI18n();
const { data, error, loading } = useCheck('ssl', toRef(props, 'domain'));

const expiryTone = computed(() => {
    const days = data.value?.days_left;
    if (days == null) return null;
    if (days < 0) return 'bad';
    return days <= 14 ? 'warn' : 'ok';
});
</script>

<template>
    <div>
        <CheckState :loading="loading" :error="error" :rows="4" />
        <template v-if="data">
            <div v-if="! data.reachable" class="flex items-center gap-3 rounded-2xl bg-fill p-4">
                <span class="pill bg-white border border-line-strong">{{ t('ssl.noHttps') }}</span>
                <span class="text-sm text-muted" dir="ltr">{{ data.error }}</span>
            </div>
            <template v-else>
                <div
                    class="flex items-center gap-3 rounded-2xl p-4 animate-pop"
                    :class="data.trusted ? 'bg-ok-tint text-ok-text' : 'bg-bad-tint text-bad-text'"
                >
                    <span class="font-display text-xl font-extrabold">{{ data.trusted ? t('ssl.valid') : t('ssl.invalid') }}</span>
                    <span v-for="problem in data.problems" :key="problem" class="pill bg-white">{{ t(`ssl.problems.${problem}`) }}</span>
                </div>
                <div class="mt-3 space-y-0.5">
                    <StatRow :label="t('ssl.issuer')">{{ data.issuer ?? '—' }}<span v-if="data.issuer_cn && data.issuer_cn !== data.issuer" class="text-subtle font-normal"> · {{ data.issuer_cn }}</span></StatRow>
                    <StatRow :label="t('ssl.expires')" :tone="expiryTone">
                        {{ formatDate(data.valid_to, locale) }}
                        <span class="text-subtle font-normal">· {{ data.days_left < 0 ? t('ssl.expiredDays', { count: Math.abs(data.days_left) }) : t('result.days', { count: data.days_left }) }}</span>
                    </StatRow>
                    <StatRow :label="t('ssl.validFrom')">{{ formatDate(data.valid_from, locale) }}</StatRow>
                    <StatRow :label="t('ssl.covers')" mono>
                        <span dir="ltr">{{ data.names.slice(0, 6).join(', ') }}<span v-if="data.names.length > 6" class="text-subtle"> +{{ data.names.length - 6 }}</span></span>
                    </StatRow>
                    <StatRow :label="t('ssl.connection')" mono :tone="/1\.[23]$/.test(data.protocol ?? '') ? 'ok' : 'warn'">
                        <span dir="ltr">{{ [data.protocol, data.cipher, data.key].filter(Boolean).join(' · ') }}</span>
                    </StatRow>
                    <StatRow v-if="data.chain?.length > 1" :label="t('ssl.chain')" mono>
                        <span dir="ltr">{{ data.chain.map((c) => c.subject).join(' → ') }}</span>
                    </StatRow>
                </div>
            </template>
        </template>
    </div>
</template>
