<script setup>
import { ref, computed } from 'vue';
import SheetSection from './SheetSection.vue';
import AppIcon from './AppIcon.vue';
import LifecycleBar from './LifecycleBar.vue';
import StatusCodes from './StatusCodes.vue';
import DnsRecords from './DnsRecords.vue';
import TldAlternatives from './TldAlternatives.vue';
import SslPanel from './SslPanel.vue';
import HttpPanel from './HttpPanel.vue';
import HostingPanel from './HostingPanel.vue';
import EmailPanel from './EmailPanel.vue';
import LookalikesPanel from './LookalikesPanel.vue';
import { useI18n } from '../i18n';
import { useToast } from '../composables/useToast';
import { downloadJson, downloadExpiryReminder } from '../utils/download';
import { relativeTime } from '../utils/dates';

const props = defineProps({
    data: { type: Object, required: true },
    refreshing: { type: Boolean, default: false },
});

const emit = defineEmits(['refresh', 'lookup']);

const { t, locale } = useI18n();
const toast = useToast();
const showRaw = ref(false);

const status = computed(() => props.data.registration_status);
const isRegistered = computed(() => status.value === 'registered');
const isAvailable = computed(() => status.value === 'available');

const stamp = computed(() => ({
    registered: { label: t('result.registered'), class: 'bg-ok-tint text-ok-text', dot: 'bg-ok', icon: 'shield' },
    available: { label: t('result.available'), class: 'bg-action-tint text-action-text', dot: 'bg-action', icon: 'sparkle' },
    unknown: { label: t('result.unknown'), class: 'bg-warn-tint text-warn-text', dot: 'bg-warn', icon: 'alert' },
}[status.value] ?? { label: status.value, class: 'bg-fill text-muted', dot: 'bg-faint', icon: 'alert' }));

const fetchedLabel = computed(() => {
    if (! props.data.fetched_at) {
        return null;
    }

    return t('result.fetched', { time: relativeTime(props.data.fetched_at, locale.value) });
});

const registrarRows = computed(() => [
    { key: 'name', icon: 'user', label: t('fields.registrar'), value: props.data.registrar },
    { key: 'iana', icon: 'hash', label: t('result.ianaId'), value: props.data.registrar_iana_id },
    { key: 'url', icon: 'external', label: t('result.website'), value: props.data.registrar_url, href: props.data.registrar_url },
    {
        key: 'abuse',
        icon: 'mail',
        label: t('result.abuse'),
        value: props.data.abuse_email,
        href: props.data.abuse_email ? `mailto:${props.data.abuse_email}` : null,
    },
    {
        key: 'abusePhone',
        icon: 'phone',
        label: props.data.abuse_email ? '' : t('result.abuse'),
        value: props.data.abuse_phone,
        href: props.data.abuse_phone ? `tel:${props.data.abuse_phone.replace(/[^\d+]/g, '')}` : null,
    },
    { key: 'owner', icon: 'user', label: t('result.owner'), value: props.data.owner },
].filter((row) => row.value));

// Section numbers depend on which sections are shown, so derive them once per record.
const sectionNumbers = computed(() => {
    const keys = [
        ...(isRegistered.value ? ['lifecycle', 'registrar', 'status', 'nameservers', 'ssl', 'http', 'hosting', 'email', 'dns', 'lookalikes'] : []),
        'alternatives',
        ...(props.data.raw ? ['raw'] : []),
    ];

    return Object.fromEntries(keys.map((key, i) => [key, i + 1]));
});

async function copy(text, message) {
    try {
        await navigator.clipboard.writeText(text);
        toast.success(message);
    } catch {
        toast.error(t('errors.generic'));
    }
}

function copyLink() {
    copy(window.location.href, t('result.linkCopied'));
}

function exportJson() {
    downloadJson(props.data, `${props.data.domain}.json`);
}

function addReminder() {
    downloadExpiryReminder(
        { domain: props.data.domain, expiresAt: props.data.expires_at, registrar: props.data.registrar },
        {
            summary: t('result.reminderSummary', { domain: props.data.domain }),
            description: t('result.reminderDescription', { domain: props.data.domain }),
        },
    );
}
</script>

<template>
    <article :aria-busy="refreshing">
        <header class="rounded-2xl bg-surface border border-line p-5 sm:p-6 animate-rise">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="font-display text-4xl sm:text-5xl font-extrabold leading-none break-all" dir="ltr">{{ data.domain }}</h1>
                    <p class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted" dir="ltr">
                        <span class="pill bg-white border border-line-strong !text-ink uppercase" lang="en">{{ data.source ?? 'whois' }}</span>
                        <span v-if="data.whois_server">{{ data.whois_server }}</span>
                        <span v-if="fetchedLabel" class="inline-flex items-center gap-1"><AppIcon name="clock" :size="14" />{{ fetchedLabel }}</span>
                    </p>
                </div>
                <span class="pill !text-sm !px-3.5 !py-2 animate-pop [animation-delay:200ms]" :class="stamp.class">
                    <span class="relative flex h-2.5 w-2.5">
                        <span class="absolute inline-flex h-full w-full rounded-full opacity-60 animate-ping" :class="stamp.dot" />
                        <span class="relative inline-flex h-2.5 w-2.5 rounded-full" :class="stamp.dot" />
                    </span>
                    {{ stamp.label }}
                </span>
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
                <button type="button" class="key key-sm" :disabled="refreshing" @click="emit('refresh')">
                    <AppIcon name="refresh" :size="15" :class="{ 'animate-spin-slow': refreshing }" />
                    {{ refreshing ? t('result.refreshing') : t('result.refresh') }}
                </button>
                <button type="button" class="key key-sm" @click="copyLink"><AppIcon name="link" :size="15" />{{ t('result.copyLink') }}</button>
                <button type="button" class="key key-sm" @click="exportJson"><AppIcon name="download" :size="15" />{{ t('result.downloadJson') }}</button>
                <button v-if="data.expires_at" type="button" class="key key-sm" @click="addReminder">
                    <AppIcon name="calendar" :size="15" />{{ t('result.addReminder') }}
                </button>
            </div>
        </header>

        <div v-if="isAvailable" class="mt-4 flex items-center gap-4 rounded-2xl bg-ok-tint p-5 sm:p-6 animate-float">
            <span class="icon-chip !h-12 !w-12 bg-white text-ok-text border border-line-strong shadow-[0_3px_0_var(--color-line-strong)] animate-pop [animation-delay:300ms]">
                <AppIcon name="check" :size="24" :stroke="2.5" />
            </span>
            <div>
                <p class="font-display text-2xl font-extrabold text-ok-text">{{ t('result.availableTitle') }}</p>
                <p class="mt-0.5 text-ink-2">{{ t('result.availableText') }}</p>
            </div>
        </div>
        <div v-else-if="! isRegistered" class="mt-4 flex items-center gap-4 rounded-2xl bg-warn-tint p-5">
            <AppIcon name="alert" :size="22" class="text-warn-text" />
            <p class="text-warn-text">{{ t('result.unknownText') }}</p>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <template v-if="isRegistered">
                <SheetSection :index="sectionNumbers.lifecycle" icon="clock" tint="bg-ok-tint text-ok-text" :title="t('result.sections.lifecycle')">
                    <LifecycleBar :created-at="data.created_at" :updated-at="data.updated_at" :expires-at="data.expires_at" />
                </SheetSection>

                <SheetSection :index="sectionNumbers.registrar" icon="user" tint="bg-violet-tint text-violet-text" :title="t('result.sections.registrar')">
                    <ul v-if="registrarRows.length" class="space-y-1">
                        <li v-for="row in registrarRows" :key="row.key" class="flex items-center gap-3 rounded-xl px-2 py-2 hover:bg-surface transition-colors">
                            <AppIcon :name="row.icon" :size="16" class="text-subtle" />
                            <span class="w-28 shrink-0 text-sm text-muted">{{ row.label }}</span>
                            <span class="min-w-0 break-words font-semibold">
                                <a v-if="row.href" :href="row.href" :target="row.key === 'url' ? '_blank' : null" rel="noopener noreferrer" class="link" dir="ltr">{{ row.value }}</a>
                                <template v-else>{{ row.value }}</template>
                            </span>
                        </li>
                    </ul>
                    <p v-else class="text-muted">{{ t('result.noRegistrar') }}</p>
                </SheetSection>

                <SheetSection :index="sectionNumbers.status" icon="lock" tint="bg-action-tint text-action-text" :title="t('result.sections.status')">
                    <StatusCodes :states="data.states ?? []" />
                </SheetSection>

                <SheetSection :index="sectionNumbers.nameservers" icon="server" tint="bg-blue-tint text-blue-text" :title="t('result.sections.nameservers')">
                    <template #aside>
                        <span
                            v-if="data.dnssec"
                            class="pill"
                            :class="/unsigned|no/i.test(data.dnssec) ? 'bg-fill text-muted' : 'bg-ok-tint text-ok-text'"
                        >
                            {{ t('result.dnssec') }} · {{ /unsigned|no/i.test(data.dnssec) ? t('result.unsigned') : t('result.signed') }}
                        </span>
                    </template>
                    <ul v-if="data.name_servers?.length" class="grid gap-1.5" dir="ltr">
                        <li v-for="ns in data.name_servers" :key="ns" class="flex items-center gap-2.5 rounded-xl bg-surface px-3 py-2 font-mono text-[13px] lowercase">
                            <span class="h-1.5 w-1.5 rounded-full bg-ok" />{{ ns }}
                        </li>
                    </ul>
                    <p v-else class="text-muted">{{ t('result.noNameservers') }}</p>
                </SheetSection>

                <SheetSection :index="sectionNumbers.ssl" icon="lock" tint="bg-ok-tint text-ok-text" :title="t('result.sections.ssl')">
                    <SslPanel :domain="data.domain" />
                </SheetSection>

                <SheetSection :index="sectionNumbers.http" icon="zap" tint="bg-action-tint text-action-text" :title="t('result.sections.http')">
                    <HttpPanel :domain="data.domain" />
                </SheetSection>

                <SheetSection :index="sectionNumbers.hosting" icon="server" tint="bg-violet-tint text-violet-text" :title="t('result.sections.hosting')">
                    <HostingPanel :domain="data.domain" />
                </SheetSection>

                <SheetSection :index="sectionNumbers.email" icon="mail" tint="bg-blue-tint text-blue-text" :title="t('result.sections.email')">
                    <EmailPanel :domain="data.domain" />
                </SheetSection>

                <SheetSection :index="sectionNumbers.dns" icon="globe" tint="bg-blue-tint text-blue-text" :title="t('result.sections.dns')" class="lg:col-span-2">
                    <DnsRecords :domain="data.domain" />
                </SheetSection>

                <SheetSection :index="sectionNumbers.lookalikes" icon="shield" tint="bg-bad-tint text-bad-text" :title="t('result.sections.lookalikes')" class="lg:col-span-2">
                    <LookalikesPanel :domain="data.domain" @lookup="emit('lookup', $event)" />
                </SheetSection>
            </template>

            <SheetSection :index="sectionNumbers.alternatives" icon="sparkle" tint="bg-violet-tint text-violet-text" :title="t('result.sections.alternatives')" class="lg:col-span-2">
                <TldAlternatives :domain="data.domain" :autoload="isAvailable" @lookup="emit('lookup', $event)" />
            </SheetSection>

            <SheetSection v-if="data.raw" :index="sectionNumbers.raw" icon="file" :title="t('result.sections.raw')" class="lg:col-span-2">
                <template #aside>
                    <div class="flex gap-2">
                        <button type="button" class="key key-sm" @click="copy(data.raw, t('result.copied'))">
                            <AppIcon name="copy" :size="14" />{{ t('result.copy') }}
                        </button>
                        <button type="button" class="key key-sm" :aria-expanded="showRaw" @click="showRaw = ! showRaw">
                            <AppIcon name="chevronDown" :size="14" class="transition-transform duration-300" :class="{ 'rotate-180': showRaw }" />
                            <span class="hidden sm:inline">{{ showRaw ? t('result.hideRaw') : t('result.showRaw') }}</span>
                        </button>
                    </div>
                </template>
                <div class="disclosure" :class="{ open: showRaw }">
                    <div>
                        <pre class="code-block max-h-[36rem] overflow-y-auto whitespace-pre-wrap break-all" dir="ltr">{{ data.raw }}</pre>
                    </div>
                </div>
                <p v-if="! showRaw" class="font-mono text-xs text-subtle truncate" dir="ltr">{{ data.raw.split('\n').slice(0, 2).join(' · ') }}</p>
            </SheetSection>
        </div>
    </article>
</template>
