<script setup>
import { toRef } from 'vue';
import CheckState from './CheckState.vue';
import { useCheck } from '../composables/useCheck';
import { useI18n } from '../i18n';

const props = defineProps({ domain: { type: String, required: true } });
const { t } = useI18n();
const { data, error, loading } = useCheck('hosting', toRef(props, 'domain'));

function flag(country) {
    if (! country || country.length !== 2) return '';
    return String.fromCodePoint(...[...country.toUpperCase()].map((c) => 0x1F1E6 + c.charCodeAt(0) - 65));
}
</script>

<template>
    <div>
        <CheckState :loading="loading" :error="error" :rows="3" />
        <template v-if="data">
            <p v-if="! data.addresses.length" class="text-muted">{{ t('hosting.none') }}</p>
            <ul v-else class="space-y-2.5">
                <li v-for="(address, i) in data.addresses" :key="address.ip" class="rounded-2xl border border-line p-4 animate-rise" :style="{ animationDelay: `${i * 60}ms` }">
                    <div class="flex flex-wrap items-center gap-2" dir="ltr">
                        <span class="pill bg-blue-tint text-blue-text">IPv{{ address.version }}</span>
                        <span class="font-mono text-[13px] font-semibold break-all">{{ address.ip }}</span>
                        <span v-if="address.country" class="ms-auto text-sm text-muted" :title="address.country">{{ flag(address.country) }} {{ address.country }}</span>
                    </div>
                    <p v-if="address.network" class="mt-2 font-display text-lg font-bold leading-tight">{{ address.network }}</p>
                    <p v-else-if="! address.public" class="mt-2 text-sm text-warn-text">{{ t('hosting.private') }}</p>
                    <dl class="mt-2 grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-1 text-sm">
                        <template v-if="address.asn">
                            <dt class="text-muted">ASN</dt>
                            <dd class="font-mono text-[13px]" dir="ltr">AS{{ address.asn }} <span v-if="address.registry" class="text-subtle">· {{ address.registry }}</span></dd>
                        </template>
                        <template v-if="address.prefix">
                            <dt class="text-muted">{{ t('hosting.prefix') }}</dt>
                            <dd class="font-mono text-[13px]" dir="ltr">{{ address.prefix }}</dd>
                        </template>
                        <dt class="text-muted">{{ t('hosting.ptr') }}</dt>
                        <dd class="font-mono text-[13px] break-all" dir="ltr">{{ address.ptr ?? '—' }}</dd>
                    </dl>
                </li>
            </ul>
            <p v-if="data.www_cname" class="mt-3 text-sm text-muted" dir="ltr">www → <span class="font-mono text-ink">{{ data.www_cname }}</span></p>
        </template>
    </div>
</template>
