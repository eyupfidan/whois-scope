<script setup>
import AppIcon from './AppIcon.vue';
import { useI18n } from '../i18n';
import { useRoute, useRouter } from 'vue-router';

const { t, locale, locales, setLocale } = useI18n();
const route = useRoute();
const router = useRouter();

function changeLocale(code) {
    setLocale(code);
    router.push({ name: route.name ?? 'home', params: { ...route.params, locale: code } });
}
</script>

<template>
    <label class="key key-sm relative !pe-7 cursor-pointer">
        <AppIcon name="globe" :size="15" class="text-muted" />
        <span class="sr-only">{{ t('nav.language') }}</span>
        <select
            :value="locale"
            class="absolute inset-0 cursor-pointer opacity-0"
            @change="changeLocale($event.target.value)"
        >
            <option v-for="item in locales" :key="item.code" :value="item.code">{{ item.label }}</option>
        </select>
        <span class="text-[13px] font-semibold uppercase">{{ locale }}</span>
        <AppIcon name="chevronDown" :size="14" class="absolute end-2 text-subtle" />
    </label>
</template>
