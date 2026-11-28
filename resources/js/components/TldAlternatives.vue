<script setup>
import { ref, computed, watch } from 'vue';
import { bulkLookup } from '../api/whois';
import AppIcon from './AppIcon.vue';
import { useI18n } from '../i18n';
import { useToast } from '../composables/useToast';
import { useApiError } from '../composables/useApiError';

const props = defineProps({
    domain: { type: String, required: true },
    autoload: { type: Boolean, default: false },
});

const emit = defineEmits(['lookup']);

const { t } = useI18n();
const toast = useToast();
const { resolve } = useApiError();

const POPULAR = ['com', 'net', 'org', 'io', 'co', 'dev', 'app', 'ai', 'xyz', 'com.tr'];
const MULTI_LEVEL = /\.(com|net|org|gov|edu|co|ac|biz|info|gen|web|k12|bel)\.[a-z]{2}$/;

const loading = ref(false);
const results = ref(null);

const label = computed(() => {
    const value = props.domain.toLowerCase();
    const suffixLength = MULTI_LEVEL.test(value) ? 2 : 1;
    const parts = value.split('.');

    return parts.slice(0, Math.max(1, parts.length - suffixLength)).join('.').split('.').pop();
});

const candidates = computed(() => POPULAR
    .map((tld) => `${label.value}.${tld}`)
    .filter((candidate) => candidate !== props.domain.toLowerCase()));

async function check() {
    loading.value = true;

    try {
        const response = await bulkLookup(candidates.value, 'summary');
        results.value = response.results;
    } catch (err) {
        toast.error(resolve(err));
    } finally {
        loading.value = false;
    }
}

watch(() => props.domain, () => {
    results.value = null;

    if (props.autoload) {
        check();
    }
}, { immediate: true });

const tone = { available: 'bg-ok text-white', registered: 'bg-fill text-muted', unknown: 'bg-warn-tint text-warn-text', error: 'bg-warn-tint text-warn-text' };
</script>

<template>
    <div>
        <div v-if="! results" class="flex flex-wrap items-center justify-between gap-4">
            <p class="text-muted">{{ t('alternatives.intro') }}</p>
            <button type="button" class="key" :disabled="loading" @click="check">
                <AppIcon :name="loading ? 'refresh' : 'sparkle'" :size="16" :class="{ 'animate-spin-slow': loading }" />
                {{ loading ? t('alternatives.checking') : t('alternatives.check', { count: candidates.length }) }}
            </button>
        </div>
        <ul v-else class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5" dir="ltr">
            <li v-for="(item, i) in results" :key="item.domain" class="animate-pop" :style="{ animationDelay: `${i * 40}ms` }">
                <button
                    type="button"
                    class="key w-full !h-auto !justify-between !py-2.5 !px-3"
                    :class="{ '!border-ok !bg-ok-tint !shadow-[0_3px_0_var(--color-ok)]': item.status === 'available' }"
                    @click="emit('lookup', item.domain)"
                >
                    <span class="truncate text-sm font-semibold">{{ item.domain }}</span>
                    <span class="pill !px-2 !py-0.5 !text-[11px]" :class="tone[item.status]">
                        {{ item.status === 'available' ? t('alternatives.free') : item.status === 'registered' ? t('alternatives.taken') : t('alternatives.unclear') }}
                    </span>
                </button>
            </li>
        </ul>
    </div>
</template>
