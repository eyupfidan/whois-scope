<script setup>
import { ref, watch, computed } from 'vue';
import { useRoute, RouterLink } from 'vue-router';
import AppIcon from '../components/AppIcon.vue';
import DomainLookupTab from '../components/DomainLookupTab.vue';
import BulkLookupTab from '../components/BulkLookupTab.vue';
import { useI18n } from '../i18n';
import { apiConfig } from '../apiConfig';

const { t, locale } = useI18n();
const route = useRoute();
const activeTab = ref('domain');
const hasResult = computed(() => route.name === 'lookup');

watch(() => route.name, (name) => {
    if (name === 'lookup') {
        activeTab.value = 'domain';
    }
}, { immediate: true });

const tabs = [
    { id: 'domain', labelKey: 'tabs.domain', icon: 'search' },
    { id: 'bulk', labelKey: 'tabs.bulk', icon: 'list' },
];

const activeIndex = computed(() => tabs.findIndex((tab) => tab.id === activeTab.value));

// Split "Who owns :highlight?" so the highlighted phrase can get the pen underline.
const titleParts = computed(() => {
    const [before, after = ''] = t('hero.title').split(':highlight');
    return { before, after };
});

const tlds = ['.com', '.net', '.org', '.io', '.dev', '.ai', '.app', '.co', '.com.tr', '.de', '.uk', '.fr', '.nl', '.xyz', '.me', '.tv', '.jp', '.eu', '.gg', '.shop', '.tech', '.cloud', '.bank', '.google'];

const trust = [
    { icon: 'globe', key: 'trust.tlds' },
    { icon: 'layers', key: 'trust.sources' },
    { icon: 'lock', key: 'trust.noSignup' },
    { icon: 'code', key: 'trust.api' },
];

const features = [
    { key: 'rdap', icon: 'layers', tint: 'bg-action-tint text-action-text' },
    { key: 'tld', icon: 'globe', tint: 'bg-violet-tint text-violet-text' },
    { key: 'dns', icon: 'server', tint: 'bg-ok-tint text-ok-text' },
    { key: 'checks', icon: 'shield', tint: 'bg-ok-tint text-ok-text' },
    { key: 'lookalikes', icon: 'alert', tint: 'bg-bad-tint text-bad-text' },
    { key: 'api', icon: 'code', tint: 'bg-blue-tint text-blue-text' },
];
</script>

<template>
    <div>
        <section class="bg-surface border-b border-line -mt-16 pt-16">
            <div class="mx-auto max-w-6xl px-4 sm:px-5" :class="hasResult ? 'pt-6 pb-10' : 'pt-14 sm:pt-20 pb-14'">
                <div v-if="! hasResult" class="text-center">
                    <h1 class="font-display font-extrabold text-[2.6rem] leading-[1.05] sm:text-[3.6rem] text-ink animate-rise">
                        {{ titleParts.before }}<span class="relative inline-block text-action whitespace-nowrap">
                            {{ t('hero.highlight') }}
                            <svg class="absolute -bottom-2 left-0 h-3 w-full text-action" viewBox="0 0 200 12" preserveAspectRatio="none" aria-hidden="true">
                                <path class="animate-pen" pathLength="1" d="M3 8 C 50 2, 110 2, 197 7" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                            </svg>
                        </span>{{ titleParts.after }}
                        <br>
                        <span class="inline-flex items-center gap-3">
                            <span class="animate-speed hidden sm:inline-flex flex-col items-end gap-1.5" aria-hidden="true">
                                <span class="block h-1 w-8 rounded-full bg-ink" />
                                <span class="block h-1 w-5 rounded-full bg-ink" />
                                <span class="block h-1 w-7 rounded-full bg-ink" />
                            </span>
                            {{ t('hero.line2') }}
                        </span>
                    </h1>
                    <p class="mx-auto mt-5 max-w-2xl text-lg sm:text-xl text-muted animate-rise [animation-delay:120ms]">
                        {{ t('hero.subtitle') }}
                    </p>
                </div>

                <div class="card overflow-hidden animate-float [animation-delay:180ms]" :class="hasResult ? '' : 'mt-10 sm:mt-12'">
                    <div class="relative grid grid-cols-2 sm:grid-cols-3 bg-ink px-0 pt-2" role="tablist">
                        <div
                            class="absolute bottom-0 h-[calc(100%-0.5rem)] [--cols:2] sm:[--cols:3] w-[calc(100%/var(--cols))] rounded-t-[20px] bg-white transition-[inset-inline-start] duration-[380ms] ease-[var(--ease-soft)]"
                            :style="{ insetInlineStart: `calc(${activeIndex} * 100% / var(--cols))` }"
                            aria-hidden="true"
                        >
                            <span class="absolute bottom-0 -start-4 h-4 w-4 bg-[radial-gradient(circle_at_0_0,transparent_16px,#fff_16.5px)] rtl:bg-[radial-gradient(circle_at_100%_0,transparent_16px,#fff_16.5px)]" />
                            <span class="absolute bottom-0 -end-4 h-4 w-4 bg-[radial-gradient(circle_at_100%_0,transparent_16px,#fff_16.5px)] rtl:bg-[radial-gradient(circle_at_0_0,transparent_16px,#fff_16.5px)]" />
                        </div>
                        <button
                            v-for="tab in tabs"
                            :key="tab.id"
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === tab.id"
                            class="relative z-10 flex h-14 items-center justify-center gap-2.5 font-semibold transition-colors duration-150 active:scale-[.96]"
                            :class="activeTab === tab.id ? 'text-ink' : 'text-white/60 hover:text-white'"
                            @click="activeTab = tab.id"
                        >
                            <span
                                class="icon-chip !h-8 !w-8 transition-all duration-200"
                                :class="activeTab === tab.id ? 'bg-white border border-line-strong shadow-[0_2px_0_var(--color-line-strong)] text-action' : 'text-current'"
                            >
                                <AppIcon :name="tab.icon" :size="17" :stroke="2" />
                            </span>
                            {{ t(tab.labelKey) }}
                        </button>
                        <RouterLink
                            :to="{ name: 'docs', params: { locale } }"
                            class="relative z-10 hidden sm:flex h-14 items-center justify-center gap-2.5 font-semibold text-white/60 hover:text-white transition-colors"
                        >
                            <span class="icon-chip !h-8 !w-8"><AppIcon name="code" :size="17" :stroke="2" /></span>
                            {{ t('tabs.api') }}
                        </RouterLink>
                    </div>

                    <div class="p-4 sm:p-6">
                        <KeepAlive>
                            <DomainLookupTab v-if="activeTab === 'domain'" />
                            <BulkLookupTab v-else />
                        </KeepAlive>
                    </div>
                </div>

                <ul v-if="! hasResult" class="mt-6 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-muted">
                    <li v-for="(item, i) in trust" :key="item.key" class="flex items-center gap-1.5 animate-rise" :style="{ animationDelay: `${400 + i * 60}ms` }">
                        <AppIcon :name="item.icon" :size="16" class="text-subtle" />
                        <span>{{ t(item.key) }}</span>
                    </li>
                </ul>
            </div>
        </section>

        <template v-if="! hasResult">
            <section class="py-12 overflow-hidden">
                <p class="text-center text-xs font-bold uppercase tracking-[0.12em] text-subtle">{{ t('marquee.label') }}</p>
                <div class="marquee mt-6 flex gap-3 [mask-image:linear-gradient(90deg,transparent,#000_10%,#000_90%,transparent)]" dir="ltr">
                    <ul v-for="copy in 2" :key="copy" class="marquee-track flex shrink-0 gap-3" :aria-hidden="copy === 2">
                        <li
                            v-for="tld in tlds"
                            :key="tld"
                            class="rounded-xl border border-line-strong bg-white px-4 py-2 font-display text-lg font-bold text-subtle shadow-[0_2px_0_var(--color-line-strong)]"
                        >
                            {{ tld }}
                        </li>
                    </ul>
                </div>
            </section>

            <section class="mx-auto max-w-6xl px-4 sm:px-5 pt-8">
                <h2 v-reveal class="text-center font-display text-3xl sm:text-[2.75rem] font-extrabold leading-tight">{{ t('features.title') }}</h2>
                <p v-reveal="1" class="mx-auto mt-3 max-w-xl text-center text-lg text-muted">{{ t('features.subtitle') }}</p>
                <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li
                        v-for="(feature, i) in features"
                        :key="feature.key"
                        v-reveal="i"
                        class="tile hover-bounce p-6 transition-transform duration-200 hover:-translate-y-1"
                    >
                        <span class="icon-chip bounce-target !h-12 !w-12" :class="feature.tint">
                            <AppIcon :name="feature.icon" :size="22" :stroke="2" />
                        </span>
                        <h3 class="mt-5 font-display text-xl font-bold">{{ t(`features.items.${feature.key}.title`) }}</h3>
                        <p class="mt-2 text-muted leading-relaxed">{{ t(`features.items.${feature.key}.text`, { max: apiConfig.bulkLimit }) }}</p>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
