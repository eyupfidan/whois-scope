<script setup>
import { ref, computed } from 'vue';
import { RouterLink } from 'vue-router';
import { bulkLookup, normalizeDomainInput } from '../api/whois';
import WhoisResultCard from './WhoisResultCard.vue';
import AppIcon from './AppIcon.vue';
import { useI18n } from '../i18n';
import { useToast } from '../composables/useToast';
import { useApiError } from '../composables/useApiError';
import { downloadBulkResultsCsv, statusLabelForItem } from '../utils/exportBulkCsv';
import { downloadJson } from '../utils/download';
import { formatDate, daysBetween } from '../utils/dates';
import { apiConfig } from '../apiConfig';

const { t, locale } = useI18n();
const toast = useToast();
const { resolve, resolveCode } = useApiError();

const LIMIT = apiConfig.bulkLimit;
const input = ref('');
const format = ref('summary');
const loading = ref(false);
const response = ref(null);
const expanded = ref(new Set());
const filter = ref('all');

const domains = computed(() => [...new Set(
    input.value
        .split(/[\s,;]+/)
        .map((d) => normalizeDomainInput(d))
        .filter(Boolean),
)]);

const overLimit = computed(() => domains.value.length > LIMIT);

const stats = computed(() => {
    const results = response.value?.results ?? [];
    const count = (status) => results.filter((r) => r.status === status).length;

    return {
        all: results.length,
        registered: count('registered'),
        available: count('available'),
        unknown: count('unknown'),
        error: count('error'),
    };
});

const visible = computed(() => {
    const results = response.value?.results ?? [];

    return filter.value === 'all' ? results : results.filter((r) => r.status === filter.value);
});

function toggle(domain) {
    const next = new Set(expanded.value);
    next.has(domain) ? next.delete(domain) : next.add(domain);
    expanded.value = next;
}

function expandAll() {
    expanded.value = new Set(visible.value.map((r) => r.domain));
}

function collapseAll() {
    expanded.value = new Set();
}

function expiryTone(item) {
    if (! item.data?.expires_at) return 'text-subtle';
    const days = daysBetween(new Date().toISOString(), item.data.expires_at);
    if (days < 0) return 'text-bad-text';
    if (days <= 30) return 'text-action-text';
    if (days <= 90) return 'text-warn-text';
    return '';
}

const statusTone = {
    registered: 'bg-ok-tint text-ok-text',
    available: 'bg-action-tint text-action-text',
    unknown: 'bg-warn-tint text-warn-text',
    error: 'bg-bad-tint text-bad-text',
};

async function submit() {
    const list = domains.value.slice(0, LIMIT);

    if (list.length === 0) {
        return;
    }

    loading.value = true;
    response.value = null;
    expanded.value = new Set();
    filter.value = 'all';

    try {
        response.value = await bulkLookup(list, format.value);

        const failed = response.value.results.filter((r) => r.status === 'error').length;

        if (failed === response.value.results.length) {
            toast.error(t('bulk.allFailed'));
        } else if (failed > 0) {
            toast.error(t('bulk.partialFailed', { count: failed }));
        }
    } catch (err) {
        toast.error(resolve(err));
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div>
        <form @submit.prevent="submit">
            <div class="flex items-center justify-between gap-4 mb-2">
                <label for="domains" class="font-semibold">{{ t('bulk.label') }}</label>
                <span
                    :key="domains.length"
                    class="pill animate-count-pop"
                    :class="overLimit ? 'bg-bad-tint text-bad-text' : domains.length ? 'bg-action-tint text-action-text' : 'bg-fill text-muted'"
                >
                    {{ domains.length }} / {{ LIMIT }}
                </span>
            </div>
            <textarea
                id="domains"
                v-model="input"
                rows="6"
                :placeholder="t('bulk.placeholder')"
                class="field px-4 py-3 font-mono text-sm leading-6 resize-y"
                spellcheck="false"
                dir="ltr"
            />
            <p class="mt-2 text-sm text-subtle">{{ t('bulk.hint', { max: LIMIT }) }}</p>

            <div class="mt-5 flex flex-wrap items-center justify-between gap-4">
                <fieldset class="inline-flex gap-1 rounded-2xl bg-fill p-1">
                    <legend class="sr-only">{{ t('domain.format') }}</legend>
                    <label
                        v-for="option in ['summary', 'full']"
                        :key="option"
                        class="cursor-pointer rounded-xl px-4 py-2 text-sm font-semibold transition-all duration-200"
                        :class="format === option ? 'bg-white text-ink shadow-[0_2px_0_var(--color-line-strong)] border border-line-strong' : 'text-muted hover:text-ink border border-transparent'"
                    >
                        <input v-model="format" type="radio" :value="option" class="sr-only" />
                        {{ t(`domain.${option}`) }}
                    </label>
                </fieldset>

                <button type="submit" class="key-dark" :disabled="loading || domains.length === 0">
                    <span>{{ loading ? t('bulk.loading') : t('bulk.submit') }}</span>
                    <span class="chip">
                        <AppIcon :name="loading ? 'refresh' : 'arrowRight'" :size="20" :stroke="2.25" :class="{ 'animate-spin-slow': loading }" />
                    </span>
                </button>
            </div>
        </form>

        <div v-if="loading" class="mt-6 space-y-2">
            <div v-for="n in Math.min(domains.length, 5)" :key="n" class="skeleton h-12" :style="{ animationDelay: `${n * 80}ms` }" />
        </div>

        <section v-if="response" class="mt-8">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex flex-wrap gap-1 rounded-2xl bg-fill p-1" role="group">
                    <button
                        v-for="key in ['all', 'registered', 'available', 'unknown', 'error']"
                        v-show="key === 'all' || stats[key] > 0"
                        :key="key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-sm font-semibold transition-all duration-200 border"
                        :class="filter === key ? 'bg-white text-ink shadow-[0_2px_0_var(--color-line-strong)] border-line-strong' : 'text-muted hover:text-ink border-transparent'"
                        @click="filter = key"
                    >
                        {{ key === 'all' ? t('bulk.filterAll') : statusLabelForItem(key, t) }}
                        <span class="pill !px-1.5 !py-0 !text-[11px]" :class="key === 'all' ? 'bg-ink text-white' : statusTone[key]">{{ stats[key] }}</span>
                    </button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="key key-sm" @click="expanded.size ? collapseAll() : expandAll()">
                        <AppIcon name="chevronDown" :size="14" class="transition-transform duration-300" :class="{ 'rotate-180': expanded.size }" />
                        {{ expanded.size ? t('bulk.collapseAll') : t('bulk.expandAll') }}
                    </button>
                    <button type="button" class="key key-sm" @click="downloadBulkResultsCsv(response.results, t)"><AppIcon name="download" :size="14" />{{ t('bulk.downloadCsv') }}</button>
                    <button type="button" class="key key-sm" @click="downloadJson(response, `whois-bulk-${new Date().toISOString().slice(0, 10)}.json`)"><AppIcon name="download" :size="14" />JSON</button>
                </div>
            </div>

            <div class="mt-4 overflow-hidden rounded-2xl border border-line">
                <div class="hidden sm:grid grid-cols-[2rem_minmax(0,1.3fr)_8rem_minmax(0,1fr)_8rem] gap-4 bg-surface px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-subtle">
                    <span />
                    <span>{{ t('bulk.columns.domain') }}</span>
                    <span>{{ t('bulk.columns.status') }}</span>
                    <span>{{ t('bulk.columns.registrar') }}</span>
                    <span class="text-end">{{ t('bulk.columns.expires') }}</span>
                </div>

                <ul class="divide-y divide-line">
                    <li
                        v-for="(item, i) in visible"
                        :key="item.domain"
                        class="animate-rise"
                        :style="{ animationDelay: `${Math.min(i, 12) * 40}ms` }"
                    >
                        <button
                            type="button"
                            class="group w-full grid grid-cols-[2rem_minmax(0,1fr)_auto] sm:grid-cols-[2rem_minmax(0,1.3fr)_8rem_minmax(0,1fr)_8rem] items-center gap-x-4 gap-y-1 px-4 py-3 text-start hover:bg-surface transition-colors"
                            :aria-expanded="expanded.has(item.domain)"
                            @click="toggle(item.domain)"
                        >
                            <span class="icon-chip !h-7 !w-7 bg-fill text-muted group-hover:text-ink transition-all">
                                <AppIcon name="chevronRight" :size="15" :stroke="2.25" class="transition-transform duration-300" :class="{ 'rotate-90': expanded.has(item.domain) }" />
                            </span>
                            <span class="font-semibold truncate" dir="ltr">{{ item.domain }}</span>
                            <span><span class="pill" :class="statusTone[item.status]">{{ statusLabelForItem(item.status, t) }}</span></span>
                            <span class="col-start-2 sm:col-start-auto text-sm text-muted truncate">
                                {{ item.status === 'error' ? resolveCode(item.code) : (item.data?.registrar ?? '—') }}
                            </span>
                            <span class="hidden sm:block text-sm font-semibold text-end" :class="expiryTone(item)">
                                {{ item.data?.expires_at ? formatDate(item.data.expires_at, locale) : '—' }}
                            </span>
                        </button>

                        <div class="disclosure" :class="{ open: expanded.has(item.domain) }">
                            <div>
                                <div class="px-4 sm:ps-16 pb-5 pt-1">
                                    <p v-if="item.status === 'error'" class="text-bad-text">{{ resolveCode(item.code) }}</p>
                                    <template v-else>
                                        <WhoisResultCard :data="item.data" :format="response.format" />
                                        <RouterLink
                                            :to="{ name: 'lookup', params: { locale, domain: item.domain } }"
                                            class="key key-sm mt-4"
                                        >
                                            {{ item.domain }} <AppIcon name="arrowRight" :size="14" />
                                        </RouterLink>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
            </div>
        </section>
    </div>
</template>
