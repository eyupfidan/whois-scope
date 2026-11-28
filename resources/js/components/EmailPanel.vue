<script setup>
import { computed, toRef } from 'vue';
import CheckState from './CheckState.vue';
import StatRow from './StatRow.vue';
import { useCheck } from '../composables/useCheck';
import { useI18n } from '../i18n';

const props = defineProps({ domain: { type: String, required: true } });
const { t } = useI18n();
const { data, error, loading } = useCheck('email', toRef(props, 'domain'));

const gradeTint = computed(() => ({
    A: 'bg-ok text-white', B: 'bg-ok-tint text-ok-text', C: 'bg-warn-tint text-warn-text', D: 'bg-action-tint text-action-text', F: 'bg-bad text-white',
}[data.value?.grade] ?? 'bg-fill text-muted'));

const spfTone = (status) => ({ strict: 'ok', soft: 'ok', redirect: 'ok', neutral: 'warn', no_all: 'warn', too_many_lookups: 'warn' }[status] ?? 'bad');
const dmarcTone = (status) => ({ enforced: 'ok', partial: 'warn', monitoring: 'warn' }[status] ?? 'bad');
</script>

<template>
    <div>
        <CheckState :loading="loading" :error="error" :rows="5" />
        <template v-if="data">
            <div class="flex items-center gap-4">
                <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl font-display text-4xl font-extrabold shadow-[0_3px_0_var(--color-line-strong)] animate-pop" :class="gradeTint">
                    {{ data.grade }}
                </span>
                <p class="text-muted">
                    {{ data.null_mx ? t('email.nullMx') : data.accepts_mail ? t('email.acceptsMail', { count: data.mx.length }) : t('email.noMx') }}
                </p>
            </div>

            <div class="mt-4 space-y-0.5">
                <StatRow label="SPF" :tone="spfTone(data.spf.status)">
                    {{ t(`email.spf.${data.spf.status}`) }}
                    <span v-if="data.spf.record" class="block truncate font-mono text-xs font-normal text-subtle" dir="ltr" :title="data.spf.record">{{ data.spf.record }}</span>
                </StatRow>
                <StatRow label="DMARC" :tone="dmarcTone(data.dmarc.status)">
                    {{ t(`email.dmarc.${data.dmarc.status}`, { policy: data.dmarc.policy ?? '', pct: data.dmarc.pct ?? 100 }) }}
                    <span v-if="data.dmarc.record" class="block truncate font-mono text-xs font-normal text-subtle" dir="ltr" :title="data.dmarc.record">{{ data.dmarc.record }}</span>
                </StatRow>
                <StatRow label="DKIM" :tone="data.dkim.selectors_found.length ? 'ok' : 'warn'">
                    <template v-if="data.dkim.selectors_found.length">{{ t('email.dkimFound') }} <span class="font-mono text-[13px] font-medium" dir="ltr">{{ data.dkim.selectors_found.join(', ') }}</span></template>
                    <template v-else>{{ t('email.dkimNotFound') }}</template>
                </StatRow>
                <StatRow label="MTA-STS" :tone="data.mta_sts ? 'ok' : null">{{ data.mta_sts ? t('email.enabled') : t('email.notSet') }}</StatRow>
                <StatRow label="TLS-RPT" :tone="data.tls_rpt ? 'ok' : null">{{ data.tls_rpt ? t('email.enabled') : t('email.notSet') }}</StatRow>
                <StatRow label="BIMI" :tone="data.bimi ? 'ok' : null">{{ data.bimi ? t('email.enabled') : t('email.notSet') }}</StatRow>
            </div>

            <ul v-if="data.mx.length" class="mt-3 flex flex-wrap gap-1.5" dir="ltr">
                <li v-for="mx in data.mx" :key="mx.host" class="pill bg-fill text-ink-2 font-mono">{{ mx.priority }} · {{ mx.host }}</li>
            </ul>
        </template>
    </div>
</template>
