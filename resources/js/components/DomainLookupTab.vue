<script setup>
import { ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { lookupDomain, normalizeDomainInput } from '../api/whois';
import RecordSheet from './RecordSheet.vue';
import AppIcon from './AppIcon.vue';
import { useI18n } from '../i18n';
import { useToast } from '../composables/useToast';
import { useApiError } from '../composables/useApiError';

const { t, locale } = useI18n();
const toast = useToast();
const { resolve } = useApiError();
const route = useRoute();
const router = useRouter();

const domain = ref('');
const loading = ref(false);
const refreshing = ref(false);
const result = ref(null);
const error = ref(null);
const historyKey = 'whois-lookup-history';
const history = ref(loadHistory());
const examples = ['github.com', 'nic.dev', 'turkiye.gov.tr', 'example.ai'];

function loadHistory() {
    try {
        const storedHistory = JSON.parse(localStorage.getItem(historyKey) ?? '[]');
        return Array.isArray(storedHistory) ? storedHistory : [];
    } catch {
        return [];
    }
}

function saveToHistory(value, status) {
    history.value = [
        { domain: value, status, lookedUpAt: new Date().toISOString() },
        ...history.value.filter((item) => item.domain !== value),
    ].slice(0, 12);
    localStorage.setItem(historyKey, JSON.stringify(history.value));
}

function clearHistory() {
    history.value = [];
    localStorage.removeItem(historyKey);
}

function go(value) {
    const normalized = normalizeDomainInput(value);

    if (! normalized) {
        return;
    }

    domain.value = normalized;

    if (route.name === 'lookup' && route.params.domain === normalized) {
        run(normalized);
        return;
    }

    router.push({ name: 'lookup', params: { locale: locale.value, domain: normalized } });
}

async function run(value, { refresh = false } = {}) {
    domain.value = value;
    error.value = null;

    if (refresh) {
        refreshing.value = true;
    } else {
        loading.value = true;
        result.value = null;
    }

    try {
        const response = await lookupDomain(value, 'full', { refresh });
        result.value = response.data;
        saveToHistory(value, response.data.registration_status);
    } catch (err) {
        const message = resolve(err);

        if (refresh) {
            toast.error(message);
        } else {
            error.value = { message, code: err?.code ?? null, domain: value };
        }
    } finally {
        loading.value = false;
        refreshing.value = false;
    }
}

watch(() => route.params.domain, (value) => {
    if (route.name === 'lookup' && value) {
        run(normalizeDomainInput(value));
    } else if (route.name === 'home') {
        result.value = null;
        error.value = null;
    }
}, { immediate: true });

const dot = { registered: 'bg-ok', available: 'bg-action', unknown: 'bg-warn' };
</script>

<template>
    <div>
        <form class="flex flex-col sm:flex-row gap-3" @submit.prevent="go(domain)">
            <label for="domain" class="sr-only">{{ t('domain.label') }}</label>
            <div class="relative flex-1">
                <AppIcon name="globe" :size="22" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-subtle" />
                <input
                    id="domain"
                    v-model="domain"
                    type="text"
                    inputmode="url"
                    :placeholder="t('domain.placeholder')"
                    class="field h-14 ps-12 pe-4 text-lg font-medium"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    dir="ltr"
                />
            </div>
            <button type="submit" class="key-dark justify-between sm:justify-start" :disabled="loading || ! domain.trim()">
                <span>{{ loading ? t('domain.loading') : t('domain.submit') }}</span>
                <span class="chip">
                    <AppIcon :name="loading ? 'refresh' : 'arrowRight'" :size="20" :stroke="2.25" :class="{ 'animate-spin-slow': loading }" />
                </span>
            </button>
        </form>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <template v-if="history.length">
                <span class="inline-flex items-center gap-1.5 text-sm text-subtle me-1">
                    <AppIcon name="history" :size="15" />{{ t('history.title') }}
                </span>
                <TransitionGroup
                    enter-active-class="animate-pop"
                    move-class="transition-transform duration-300"
                >
                    <button
                        v-for="item in history.slice(0, 6)"
                        :key="item.domain"
                        type="button"
                        class="key key-sm"
                        :title="t('history.lookupAgain')"
                        @click="go(item.domain)"
                    >
                        <span class="h-2 w-2 rounded-full" :class="dot[item.status] ?? 'bg-faint'" aria-hidden="true" />
                        <span dir="ltr">{{ item.domain }}</span>
                    </button>
                </TransitionGroup>
                <button type="button" class="ms-auto inline-flex items-center gap-1 text-sm text-subtle hover:text-bad-text transition-colors" :title="t('history.description')" @click="clearHistory">
                    <AppIcon name="trash" :size="14" />{{ t('history.clear') }}
                </button>
            </template>
            <template v-else>
                <span class="text-sm text-subtle me-1">{{ t('hero.tryLabel') }}</span>
                <button v-for="example in examples" :key="example" type="button" class="key key-sm" dir="ltr" @click="go(example)">
                    {{ example }}
                </button>
            </template>
        </div>

        <div v-if="loading" class="mt-6 rounded-2xl border border-line bg-surface p-5" aria-live="polite">
            <div class="flex items-center gap-3">
                <span class="icon-chip bg-white border border-line-strong text-action">
                    <AppIcon name="refresh" :size="18" :stroke="2" class="animate-spin-slow" />
                </span>
                <div>
                    <p class="font-display text-xl font-bold" dir="ltr">{{ domain }}</p>
                    <p class="text-sm text-muted">{{ t('domain.loading') }}</p>
                </div>
            </div>
            <div class="mt-5 grid gap-3 sm:grid-cols-3">
                <div v-for="n in 3" :key="n" class="rounded-xl bg-white border border-line p-4 space-y-2.5">
                    <div class="skeleton h-3 w-1/3" />
                    <div class="skeleton h-5 w-2/3" />
                </div>
            </div>
        </div>

        <div v-else-if="error" class="mt-6 flex items-start gap-4 rounded-2xl border border-line bg-bad-tint/60 p-5 animate-rise" role="alert">
            <span class="icon-chip !h-11 !w-11 bg-white border border-line-strong text-bad-text animate-pop">
                <AppIcon name="alert" :size="20" :stroke="2" />
            </span>
            <div class="flex-1">
                <p class="font-display text-xl font-bold" dir="ltr">{{ error.domain }}</p>
                <p class="mt-1 text-ink-2">{{ error.message }}</p>
                <button
                    v-if="! ['invalid_domain', 'unsupported_tld'].includes(error.code)"
                    type="button"
                    class="key key-sm mt-4"
                    @click="run(error.domain)"
                >
                    <AppIcon name="refresh" :size="15" />{{ t('result.refresh') }}
                </button>
            </div>
        </div>

        <RecordSheet
            v-else-if="result"
            :data="result"
            :refreshing="refreshing"
            class="mt-6"
            @refresh="run(result.domain, { refresh: true })"
            @lookup="go"
        />
    </div>
</template>
