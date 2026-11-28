<script setup>
import { computed } from 'vue';
import { useI18n } from '../i18n';
import { eppCode, eppUrl, isLock, isAlarming } from '../utils/epp';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    states: { type: Array, default: () => [] },
});

const { t } = useI18n();

const items = computed(() => {
    const seen = new Set();

    return props.states
        .map((raw) => ({ raw, code: eppCode(raw) }))
        .filter(({ raw, code }) => {
            const key = code ?? raw.toLowerCase();
            if (seen.has(key)) return false;
            seen.add(key);
            return true;
        });
});

const lockCount = computed(() => {
    const codes = new Set(items.value.map(({ code }) => code));
    const kinds = ['Transfer', 'Update', 'Delete'];

    return kinds.filter((kind) => codes.has(`client${kind}Prohibited`) || codes.has(`server${kind}Prohibited`)).length;
});
</script>

<template>
    <div v-if="items.length">
        <ul class="space-y-2">
            <li
                v-for="item in items"
                :key="item.raw"
                class="flex items-start gap-3 rounded-xl border border-line px-3 py-2.5"
                :class="isAlarming(item.code) ? 'bg-bad-tint border-transparent' : 'bg-white'"
            >
                <span
                    class="icon-chip !h-7 !w-7 mt-0.5"
                    :class="isAlarming(item.code) ? 'bg-white text-bad-text' : isLock(item.code) ? 'bg-ok-tint text-ok-text' : 'bg-fill text-muted'"
                >
                    <AppIcon :name="isAlarming(item.code) ? 'alert' : isLock(item.code) ? 'lock' : 'check'" :size="14" :stroke="2.25" />
                </span>
                <span class="min-w-0">
                    <a v-if="item.code" :href="eppUrl(item.code)" target="_blank" rel="noopener noreferrer" class="link text-sm font-semibold" dir="ltr">{{ item.code }}</a>
                    <span v-else class="text-sm font-semibold" dir="ltr">{{ item.raw }}</span>
                    <span class="block text-sm text-muted" :class="{ '!text-bad-text': isAlarming(item.code) }">
                        {{ item.code ? t(`epp.${item.code}`) : t('epp.unknownCode') }}
                    </span>
                </span>
            </li>
        </ul>
        <div class="mt-4 flex items-center gap-2 text-sm text-muted">
            <span class="flex gap-1" aria-hidden="true">
                <span v-for="n in 3" :key="n" class="h-2 w-5 rounded-full" :class="n <= lockCount ? 'bg-ok' : 'bg-fill'" />
            </span>
            {{ t('result.locks', { count: lockCount }) }}
        </div>
    </div>
    <p v-else class="text-muted">{{ t('result.noStatus') }}</p>
</template>
