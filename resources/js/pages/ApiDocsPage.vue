<script setup>
import { computed } from 'vue';
import { useI18n } from '../i18n';

const { t } = useI18n();

const origin = window.location.origin;
const baseUrl = computed(() => `${origin}/api/v1`);

const toc = [
    ['overview', 'docs.baseUrl'],
    ['limits', 'docs.rateLimits'],
    ['sources', 'docs.sources'],
    ['single', 'docs.singleTitle'],
    ['bulk', 'docs.bulkTitle'],
    ['dns', 'docs.dnsTitle'],
    ['errors', 'docs.errors'],
];

const limits = [
    ['docs.rateSingle', 'GET /whois/{domain}', 60],
    ['docs.rateRefresh', 'GET /whois/{domain}?refresh=1', 10],
    ['docs.rateBulk', 'POST /whois/bulk', 10],
    ['docs.rateDns', 'GET /dns/{domain}', 60],
];

const fullResponse = `{
  "data": {
    "domain": "github.com",
    "registration_status": "registered",
    "source": "whois",
    "whois_server": "whois.markmonitor.com",
    "registrar": "MarkMonitor, Inc.",
    "registrar_iana_id": "292",
    "registrar_url": "http://www.markmonitor.com",
    "abuse_email": "abusecomplaints@markmonitor.com",
    "abuse_phone": "+1.2086851750",
    "owner": null,
    "created_at": "2007-10-09T18:20:50+00:00",
    "updated_at": "2024-09-07T09:16:33+00:00",
    "expires_at": "2026-10-09T18:20:50+00:00",
    "name_servers": ["dns1.p08.nsone.net", "ns-520.awsdns-01.net"],
    "states": ["clientTransferProhibited", "clientDeleteProhibited"],
    "dnssec": "unsigned",
    "fetched_at": "2026-11-29T10:12:03+00:00",
    "raw": "Domain Name: github.com\\n..."
  }
}`;

const bulkResponse = `{
  "format": "summary",
  "results": [
    { "domain": "github.com", "status": "registered", "data": { ... } },
    { "domain": "nic.az", "status": "error", "code": "unsupported_tld", "message": "..." }
  ]
}`;

const dnsResponse = `{
  "data": {
    "domain": "github.com",
    "records": {
      "A":   [{ "ttl": 60, "value": "140.82.121.3" }],
      "MX":  [{ "ttl": 3600, "value": "github-com.mail.protection.outlook.com", "priority": 0 }],
      "NS":  [{ "ttl": 900, "value": "dns1.p08.nsone.net" }],
      "TXT": [{ "ttl": 300, "value": "v=spf1 ip4:192.30.252.0/22 ..." }],
      "SOA": [{ "ttl": 900, "value": "ns-1707.awsdns-21.co.uk", "rname": "...", "serial": 1 }],
      "AAAA": [], "CNAME": [], "CAA": []
    },
    "resolved_at": "2026-11-29T10:12:04+00:00"
  }
}`;
</script>

<template>
    <div class="bg-surface border-b border-line -mt-16 pt-16">
        <div class="mx-auto max-w-6xl px-5 pt-14 pb-12 text-center">
            <span class="pill bg-white border border-line-strong animate-pop">REST · JSON</span>
            <h1 class="mt-5 font-display font-extrabold text-[2.6rem] sm:text-[3.6rem] leading-[1.05] animate-rise">{{ t('docs.title') }}</h1>
            <p class="mx-auto mt-4 max-w-2xl text-lg text-muted animate-rise [animation-delay:120ms]">{{ t('docs.subtitle') }}</p>
        </div>
    </div>
    <div class="mx-auto max-w-6xl px-5">

        <div class="mt-10 grid gap-8 lg:grid-cols-[12rem_minmax(0,1fr)]">
            <nav class="hidden lg:block">
                <ol class="sticky top-28 space-y-1 text-sm">
                    <li v-for="[id, key] in toc" :key="id">
                        <a :href="`#${id}`" class="block rounded-xl px-3 py-2 font-medium text-muted hover:bg-fill hover:text-ink transition-colors">{{ t(key) }}</a>
                    </li>
                </ol>
            </nav>

            <div class="space-y-5 min-w-0">
                <section v-reveal id="overview" class="scroll-mt-24 tile p-5 sm:p-7 space-y-6">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.baseUrl') }}</h2>
                    <pre class="code-block" dir="ltr">{{ baseUrl }}</pre>
                    <div class="grid sm:grid-cols-2 gap-8">
                        <div>
                            <h3 class="font-display text-lg font-bold">{{ t('docs.auth') }}</h3>
                            <p class="mt-2 text-sm text-ink-2 leading-relaxed">{{ t('docs.authText') }}</p>
                        </div>
                        <div>
                            <h3 class="font-display text-lg font-bold">{{ t('docs.caching') }}</h3>
                            <p class="mt-2 text-sm text-ink-2 leading-relaxed">{{ t('docs.cachingText', { ttl: '3600' }) }}</p>
                        </div>
                    </div>
                </section>

                <section v-reveal id="limits" class="scroll-mt-24 tile p-5 sm:p-7">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.rateLimits') }}</h2>
                    <table class="mt-5 w-full text-sm">
                        <tbody>
                            <tr v-for="[key, path, limit] in limits" :key="path" class="border-b border-line">
                                <td class="py-2.5 pe-4">{{ t(key) }}</td>
                                <td class="py-2.5 pe-4 font-mono text-xs text-ink-2" dir="ltr">{{ path }}</td>
                                <td class="py-2.5 font-mono text-xs text-end whitespace-nowrap">{{ limit }} {{ t('docs.perMinute') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <section v-reveal id="sources" class="scroll-mt-24 tile p-5 sm:p-7">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.sources') }}</h2>
                    <p class="mt-5 text-sm text-ink-2 leading-relaxed max-w-3xl">{{ t('docs.sourcesText') }}</p>
                    <dl class="mt-6 grid sm:grid-cols-2 gap-6">
                        <div>
                            <dt class="font-mono text-sm">format=summary</dt>
                            <dd class="mt-1 text-sm text-ink-2">{{ t('docs.formatSummary') }}</dd>
                        </div>
                        <div>
                            <dt class="font-mono text-sm">format=full</dt>
                            <dd class="mt-1 text-sm text-ink-2">{{ t('docs.formatFull') }}</dd>
                        </div>
                    </dl>
                </section>

                <section v-reveal id="single" class="scroll-mt-24 tile p-5 sm:p-7 space-y-5">
                    <h2 class="flex items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                        <span class="pill bg-ok-tint text-ok-text">GET</span>/whois/{domain}
                    </h2>
                    <p class="text-sm text-ink-2">{{ t('docs.singleDesc') }}</p>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.queryParams') }}</h3>
                        <table class="w-full font-mono text-xs" dir="ltr">
                            <tbody>
                                <tr class="border-b border-line"><td class="py-2 pe-4">format</td><td class="py-2 text-ink-2">summary | full (default summary)</td></tr>
                                <tr class="border-b border-line"><td class="py-2 pe-4">refresh</td><td class="py-2 text-ink-2">1 = bypass cache</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.example') }}</h3>
                        <pre class="code-block" dir="ltr">curl "{{ baseUrl }}/whois/github.com?format=full"</pre>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.response') }}</h3>
                        <pre class="code-block" dir="ltr">{{ fullResponse }}</pre>
                    </div>
                </section>

                <section v-reveal id="bulk" class="scroll-mt-24 tile p-5 sm:p-7 space-y-5">
                    <h2 class="flex items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                        <span class="pill bg-action-tint text-action-text">POST</span>/whois/bulk
                    </h2>
                    <p class="text-sm text-ink-2">{{ t('docs.bulkDesc') }}</p>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.example') }}</h3>
                        <pre class="code-block" dir="ltr">curl -X POST "{{ baseUrl }}/whois/bulk" \
  -H "Content-Type: application/json" \
  -d '{"domains":["github.com","nic.az"],"format":"summary"}'</pre>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.response') }}</h3>
                        <pre class="code-block" dir="ltr">{{ bulkResponse }}</pre>
                    </div>
                </section>

                <section v-reveal id="dns" class="scroll-mt-24 tile p-5 sm:p-7 space-y-5">
                    <h2 class="flex items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                        <span class="pill bg-ok-tint text-ok-text">GET</span>/dns/{domain}
                    </h2>
                    <p class="text-sm text-ink-2">{{ t('docs.dnsDesc') }}</p>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.example') }}</h3>
                        <pre class="code-block" dir="ltr">curl "{{ baseUrl }}/dns/github.com"</pre>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.response') }}</h3>
                        <pre class="code-block" dir="ltr">{{ dnsResponse }}</pre>
                    </div>
                </section>

                <section v-reveal id="errors" class="scroll-mt-24 tile p-5 sm:p-7">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.errors') }}</h2>
                    <p class="mt-3 text-sm text-ink-2">
                        <code class="font-mono text-xs">{ "message": "…", "code": "invalid_domain" }</code>
                    </p>
                    <dl class="mt-4">
                        <div v-for="code in ['422', '429', '502']" :key="code" class="flex gap-6 py-2.5 border-b border-line text-sm">
                            <dt class="font-mono text-bad-text w-10 shrink-0">{{ code }}</dt>
                            <dd class="text-ink-2">{{ t(`docs.error${code}`) }}</dd>
                        </div>
                    </dl>
                </section>
            </div>
        </div>
    </div>
</template>
