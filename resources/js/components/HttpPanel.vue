<script setup>
import { computed, toRef } from 'vue';
import AppIcon from './AppIcon.vue';
import CheckState from './CheckState.vue';
import StatRow from './StatRow.vue';
import { useCheck } from '../composables/useCheck';
import { useI18n } from '../i18n';

const props = defineProps({ domain: { type: String, required: true } });
const { t } = useI18n();
const { data, error, loading } = useCheck('http', toRef(props, 'domain'));

const headers = computed(() => Object.entries(data.value?.security_headers ?? {}));
const headerCount = computed(() => headers.value.filter(([, value]) => value).length);

function statusTint(status) {
    if (status == null) return 'bg-bad-tint text-bad-text';
    if (status >= 500) return 'bg-bad-tint text-bad-text';
    if (status >= 400) return 'bg-warn-tint text-warn-text';
    if (status >= 300) return 'bg-blue-tint text-blue-text';
    return 'bg-ok-tint text-ok-text';
}
</script>

<template>
    <div>
        <CheckState :loading="loading" :error="error" :rows="4" />
        <template v-if="data">
            <ol class="space-y-1.5" dir="ltr">
                <li v-for="(hop, i) in data.hops" :key="i" class="flex items-center gap-2.5 rounded-xl bg-surface px-3 py-2 text-sm animate-rise" :style="{ animationDelay: `${i * 60}ms` }">
                    <span class="pill shrink-0 font-mono" :class="statusTint(hop.status)">{{ hop.status ?? '×' }}</span>
                    <span class="min-w-0 flex-1 truncate font-mono text-[13px]">{{ hop.url }}</span>
                    <span class="shrink-0 font-mono text-xs text-subtle">{{ hop.ms }} ms</span>
                </li>
            </ol>
            <p v-if="data.error" class="mt-3 text-sm text-bad-text">{{ t(`http.errors.${data.error}`) }}</p>

            <div class="mt-3 space-y-0.5">
                <StatRow :label="t('http.https')" :tone="data.https ? 'ok' : 'bad'">
                    {{ data.https ? (data.redirects_to_https ? t('http.httpsRedirect') : t('http.httpsYes')) : t('http.httpsNo') }}
                </StatRow>
                <StatRow :label="t('http.time')" :tone="data.total_ms > 2000 ? 'warn' : 'ok'">{{ data.total_ms }} ms</StatRow>
                <StatRow v-if="data.server" :label="t('http.server')" mono><span dir="ltr">{{ data.server }}<span v-if="data.powered_by" class="text-subtle"> · {{ data.powered_by }}</span></span></StatRow>
            </div>

            <div v-if="data.reachable" class="mt-4">
                <p class="text-sm text-muted">{{ t('http.securityHeaders', { count: headerCount, total: headers.length }) }}</p>
                <ul class="mt-2 flex flex-wrap gap-1.5" dir="ltr">
                    <li
                        v-for="[name, value] in headers"
                        :key="name"
                        class="pill"
                        :class="value ? 'bg-ok-tint text-ok-text' : 'bg-fill text-subtle line-through decoration-1'"
                        :title="value ?? ''"
                    >
                        <AppIcon :name="value ? 'check' : 'x'" :size="11" :stroke="2.5" />{{ name }}
                    </li>
                </ul>
            </div>
        </template>
    </div>
</template>
