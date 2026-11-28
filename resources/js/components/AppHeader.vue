<script setup>
import AppLogo from './AppLogo.vue';
import AppIcon from './AppIcon.vue';
import LanguageSwitcher from './LanguageSwitcher.vue';
import { useI18n } from '../i18n';
import { computed, onMounted, onBeforeUnmount, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';

const { t, locale } = useI18n();
const route = useRoute();
const homeRoute = computed(() => ({ name: 'home', params: { locale: locale.value } }));
const docsRoute = computed(() => ({ name: 'docs', params: { locale: locale.value } }));
const onDocs = computed(() => route.name === 'docs');

// Once the page scrolls, the bar detaches into a floating rounded panel.
const floating = ref(false);
const onScroll = () => { floating.value = window.scrollY > 8; };
onMounted(() => { onScroll(); window.addEventListener('scroll', onScroll, { passive: true }); });
onBeforeUnmount(() => window.removeEventListener('scroll', onScroll));
</script>

<template>
    <header class="sticky top-0 z-30 transition-[padding] duration-300 ease-[var(--ease-out)]" :class="floating ? 'px-3 pt-3' : 'px-0 pt-0'">
        <div
            class="mx-auto flex h-16 items-center justify-between gap-4 border transition-all duration-300 ease-[var(--ease-out)]"
            :class="floating
                ? 'max-w-6xl rounded-2xl border-line bg-white/95 px-4 shadow-[0_3px_0_var(--color-line-strong),var(--shadow-lift)] backdrop-blur'
                : 'max-w-6xl border-transparent bg-transparent px-5'"
        >
            <RouterLink :to="homeRoute" class="hover-bounce flex items-center gap-2.5">
                <span class="bounce-target inline-block"><AppLogo /></span>
                <span class="font-display text-xl font-extrabold tracking-tight">whoisscope</span>
            </RouterLink>

            <nav class="flex items-center gap-1.5 text-[15px]">
                <RouterLink
                    :to="homeRoute"
                    class="hidden sm:inline-flex items-center gap-1.5 rounded-xl px-3 py-2 font-medium transition-colors"
                    :class="! onDocs ? 'text-ink' : 'text-muted hover:text-ink hover:bg-fill'"
                >
                    <AppIcon name="search" :size="16" />{{ t('nav.home') }}
                </RouterLink>
                <RouterLink
                    :to="docsRoute"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 font-medium transition-colors"
                    :class="onDocs ? 'text-ink' : 'text-muted hover:text-ink hover:bg-fill'"
                >
                    <AppIcon name="code" :size="16" />{{ t('nav.apiDocs') }}
                </RouterLink>
                <LanguageSwitcher class="ms-1.5" />
            </nav>
        </div>
    </header>
</template>
