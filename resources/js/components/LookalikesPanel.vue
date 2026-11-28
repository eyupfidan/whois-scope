<script setup>
import { computed, ref, toRef } from 'vue';
import AppIcon from './AppIcon.vue';
import CheckState from './CheckState.vue';
import { useCheck } from '../composables/useCheck';
import { useI18n } from '../i18n';

const props = defineProps({ domain: { type: String, required: true } });
const emit = defineEmits(['lookup']);
const { t } = useI18n();
const { data, error, loading, load } = useCheck('lookalikes', toRef(props, 'domain'), { lazy: true });

const showAll = ref(false);
const registered = computed(() => (data.value?.results ?? []).filter((r) => r.status === 'registered'));
const visible = computed(() => (showAll.value ? data.value.results : registered.value.slice(0, 24)));
</script>

<template>
    <div>
        <div v-if="! data" class="flex flex-wrap items-center justify-between gap-4">
            <p class="max-w-xl text-muted">{{ t('lookalikes.intro') }}</p>
            <button type="button" class="key" :disabled="loading" @click="load">
                <AppIcon :name="loading ? 'refresh' : 'shield'" :size="16" :class="{ 'animate-spin-slow': loading }" />
                {{ loading ? t('lookalikes.scanning') : t('lookalikes.scan') }}
            </button>
        </div>
        <CheckState v-if="error" :error="error" />

        <template v-if="data">
            <div class="flex flex-wrap items-center gap-3">
                <span class="font-display text-3xl font-extrabold" :class="data.registered ? 'text-action-text' : 'text-ok-text'">{{ data.registered }}</span>
                <span class="text-muted">{{ t('lookalikes.summary', { registered: data.registered, checked: data.checked }) }}</span>
                <button type="button" class="key key-sm ms-auto" @click="showAll = ! showAll">
                    {{ showAll ? t('lookalikes.onlyRegistered') : t('lookalikes.showAll', { count: data.checked }) }}
                </button>
            </div>

            <ul class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3" dir="ltr">
                <li v-for="(item, i) in visible" :key="item.domain" class="animate-pop" :style="{ animationDelay: `${Math.min(i, 20) * 30}ms` }">
                    <button
                        type="button"
                        class="key w-full !h-auto !justify-between !py-2 !px-3 text-start"
                        :class="{ '!bg-surface !shadow-none': item.status !== 'registered' }"
                        :disabled="item.status === 'unknown'"
                        @click="emit('lookup', item.domain)"
                    >
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold">{{ item.domain }}</span>
                            <span class="block text-[11px] font-medium text-subtle">{{ t(`lookalikes.kinds.${item.kind}`) }}</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-1">
                            <span v-if="item.mail" class="pill !px-1.5 bg-bad-tint text-bad-text" :title="t('lookalikes.mail')"><AppIcon name="mail" :size="12" :stroke="2.25" /></span>
                            <span v-if="item.website" class="pill !px-1.5 bg-warn-tint text-warn-text" :title="t('lookalikes.website')"><AppIcon name="globe" :size="12" :stroke="2.25" /></span>
                            <span v-if="item.status !== 'registered'" class="pill !px-2 !text-[11px]" :class="item.status === 'available' ? 'bg-ok-tint text-ok-text' : 'bg-fill text-subtle'">
                                {{ item.status === 'available' ? t('alternatives.free') : '?' }}
                            </span>
                        </span>
                    </button>
                </li>
            </ul>
            <p class="mt-3 text-xs text-subtle">{{ t('lookalikes.legend') }}</p>
        </template>
    </div>
</template>
