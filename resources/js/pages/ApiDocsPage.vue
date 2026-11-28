<script setup>
import { computed } from 'vue';
import AppIcon from '../components/AppIcon.vue';
import { useI18n } from '../i18n';
import { apiConfig, rateLimitFor } from '../apiConfig';

const { t } = useI18n();

const baseUrl = `${window.location.origin}/api/v1`;

const toc = [
    ['overview', 'docs.baseUrl'],
    ['limits', 'docs.rateLimits'],
    ['sources', 'docs.sources'],
    ['single', 'docs.singleTitle'],
    ['bulk', 'docs.bulkTitle'],
    ['dns', 'docs.dnsTitle'],
    ['checks', 'docs.checksTitle'],
    ['lookalikes', 'docs.lookalikesTitle'],
    ['errors', 'docs.errors'],
];

// One row per budget: the four live checks share a single limit.
const limits = computed(() => {
    const rows = [];
    const seenShared = new Set();

    for (const endpoint of apiConfig.endpoints) {
        if (endpoint.shared_limit) {
            if (seenShared.has(endpoint.shared_limit)) continue;
            seenShared.add(endpoint.shared_limit);
            rows.push({
                label: t('docs.rateChecks'),
                path: 'GET /' + apiConfig.endpoints.filter((e) => e.shared_limit === endpoint.shared_limit).map((e) => e.path.split('/')[1]).join(' · /'),
                limit: endpoint.rate_limit,
            });
            continue;
        }

        const key = {
            '/whois/{domain}': 'docs.rateSingle',
            '/whois/{domain}?refresh=1': 'docs.rateRefresh',
            '/whois/bulk': 'docs.rateBulk',
            '/dns/{domain}': 'docs.rateDns',
            '/lookalikes/{domain}': 'docs.rateLookalikes',
        }[endpoint.path];

        rows.push({ label: key ? t(key) : endpoint.path, path: `${endpoint.method} ${endpoint.path}`, limit: endpoint.rate_limit });
    }

    return rows;
});

const checks = [
    { kind: 'ssl', icon: 'lock' },
    { kind: 'http', icon: 'zap' },
    { kind: 'hosting', icon: 'server' },
    { kind: 'email', icon: 'mail' },
];

const errorCodes = [
    ['422', 'invalid_domain'],
    ['422', 'unsupported_tld'],
    ['422', 'unsafe_target'],
    ['404', 'not_found'],
    ['405', 'method_not_allowed'],
    ['429', 'rate_limited'],
    ['502', 'lookup_failed'],
];

const fullResponse = `{
  "data": {
    "domain": "github.com",
    "registration_status": "registered",
    "source": "whois",
    "whois_server": "whois.markmonitor.com",
    "registrar": "MarkMonitor, Inc.",
    "registrar_iana_id": "292",
    "abuse_email": "abusecomplaints@markmonitor.com",
    "created_at": "2007-10-09T18:20:50+00:00",
    "expires_at": "2028-10-09T18:20:50+00:00",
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
      "A":  [{ "ttl": 60, "value": "140.82.121.3" }],
      "MX": [{ "ttl": 3600, "value": "github-com.mail.protection.outlook.com", "priority": 0 }],
      "NS": [{ "ttl": 900, "value": "dns1.p08.nsone.net" }],
      "TXT": [ ... ], "SOA": [ ... ], "AAAA": [], "CNAME": [], "CAA": [ ... ]
    },
    "resolved_at": "2026-11-29T10:12:04+00:00"
  }
}`;

const checkExamples = {
    ssl: `{ "data": { "trusted": true, "problems": [], "issuer": "Sectigo Limited",
  "valid_to": "2027-01-28T23:59:59+00:00", "days_left": 60,
  "names": ["github.com", "www.github.com"], "protocol": "TLSv1.3", ... } }`,
    http: `{ "data": { "status": 200, "https": true, "redirects_to_https": true,
  "total_ms": 320, "server": "github.com",
  "hops": [{ "url": "http://github.com/", "status": 301, "ms": 110 }, ...],
  "security_headers": { "strict-transport-security": "max-age=31536000", ... } } }`,
    hosting: `{ "data": { "addresses": [{ "ip": "140.82.121.3", "version": 4,
  "ptr": "lb-140-82-121-3-fra.github.com", "asn": 36459,
  "prefix": "140.82.121.0/24", "country": "US", "network": "GITHUB - GitHub, Inc., US" }] } }`,
    email: `{ "data": { "grade": "A", "accepts_mail": true,
  "spf": { "status": "soft", "lookups": 8 }, "dmarc": { "status": "enforced", "policy": "quarantine" },
  "dkim": { "selectors_found": ["google", "selector1"] }, "mta_sts": null, ... } }`,
};

const lookalikeResponse = `{
  "data": {
    "domain": "github.com", "checked": 80, "registered": 68,
    "results": [
      { "domain": "gthub.com", "kind": "omission", "status": "registered", "website": true, "mail": true },
      { "domain": "githuh.com", "kind": "replacement", "status": "available", "website": false, "mail": false }
    ]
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
                <section id="overview" v-reveal class="scroll-mt-24 tile p-5 sm:p-7 space-y-6">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.baseUrl') }}</h2>
                    <a :href="baseUrl" target="_blank" rel="noopener" class="code-block flex items-center justify-between gap-4 hover:bg-ink-2 transition-colors" dir="ltr">
                        <span>{{ baseUrl }}</span>
                        <AppIcon name="external" :size="16" class="text-action shrink-0" />
                    </a>
                    <p class="text-sm text-muted -mt-3">{{ t('docs.indexText') }}</p>
                    <div class="grid sm:grid-cols-2 gap-8">
                        <div>
                            <h3 class="font-display text-lg font-bold">{{ t('docs.auth') }}</h3>
                            <p class="mt-2 text-sm text-ink-2 leading-relaxed">{{ t('docs.authText') }}</p>
                        </div>
                        <div>
                            <h3 class="font-display text-lg font-bold">{{ t('docs.caching') }}</h3>
                            <p class="mt-2 text-sm text-ink-2 leading-relaxed">
                                {{ t('docs.cachingText', { ttl: apiConfig.cacheTtl.whois, dns: Math.round(apiConfig.cacheTtl.dns / 60), checks: Math.round(apiConfig.cacheTtl.diagnostics / 60), lookalikes: Math.round(apiConfig.cacheTtl.lookalikes / 60) }) }}
                            </p>
                        </div>
                    </div>
                </section>

                <section id="limits" v-reveal class="scroll-mt-24 tile p-5 sm:p-7">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.rateLimits') }}</h2>
                    <p class="mt-2 text-sm text-muted">{{ t('docs.rateLimitsText') }}</p>
                    <table class="mt-5 w-full text-sm">
                        <tbody>
                            <tr v-for="row in limits" :key="row.path" class="border-b border-line last:border-0">
                                <td class="py-2.5 pe-4 font-medium">{{ row.label }}</td>
                                <td class="py-2.5 pe-4 font-mono text-xs text-ink-2" dir="ltr">{{ row.path }}</td>
                                <td class="py-2.5 text-end whitespace-nowrap"><span class="pill bg-fill text-ink">{{ row.limit }} {{ t('docs.perMinute') }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="mt-4 text-sm text-muted">{{ t('docs.bulkSize', { max: apiConfig.bulkLimit }) }}</p>
                </section>

                <section id="sources" v-reveal class="scroll-mt-24 tile p-5 sm:p-7">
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

                <section id="single" v-reveal class="scroll-mt-24 tile p-5 sm:p-7 space-y-5">
                    <h2 class="flex flex-wrap items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                        <span class="pill bg-ok-tint text-ok-text">GET</span>/whois/{domain}
                        <span class="pill bg-fill text-muted font-sans">{{ rateLimitFor('/whois/{domain}') }} {{ t('docs.perMinute') }}</span>
                    </h2>
                    <p class="text-sm text-ink-2">{{ t('docs.singleDesc') }}</p>
                    <div>
                        <h3 class="text-sm font-semibold text-muted mb-2">{{ t('docs.queryParams') }}</h3>
                        <table class="w-full font-mono text-xs" dir="ltr">
                            <tbody>
                                <tr class="border-b border-line"><td class="py-2 pe-4">format</td><td class="py-2 text-ink-2">summary | full (default summary)</td></tr>
                                <tr><td class="py-2 pe-4">refresh</td><td class="py-2 text-ink-2">1 = bypass cache ({{ rateLimitFor('/whois/{domain}?refresh=1') }} / min)</td></tr>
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

                <section id="bulk" v-reveal class="scroll-mt-24 tile p-5 sm:p-7 space-y-5">
                    <h2 class="flex flex-wrap items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                        <span class="pill bg-action-tint text-action-text">POST</span>/whois/bulk
                        <span class="pill bg-fill text-muted font-sans">{{ rateLimitFor('/whois/bulk') }} {{ t('docs.perMinute') }}</span>
                    </h2>
                    <p class="text-sm text-ink-2">{{ t('docs.bulkDesc', { max: apiConfig.bulkLimit }) }}</p>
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

                <section id="dns" v-reveal class="scroll-mt-24 tile p-5 sm:p-7 space-y-5">
                    <h2 class="flex flex-wrap items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                        <span class="pill bg-ok-tint text-ok-text">GET</span>/dns/{domain}
                        <span class="pill bg-fill text-muted font-sans">{{ rateLimitFor('/dns/{domain}') }} {{ t('docs.perMinute') }}</span>
                    </h2>
                    <p class="text-sm text-ink-2">{{ t('docs.dnsDesc') }}</p>
                    <pre class="code-block" dir="ltr">curl "{{ baseUrl }}/dns/github.com"</pre>
                    <pre class="code-block" dir="ltr">{{ dnsResponse }}</pre>
                </section>

                <section id="checks" v-reveal class="scroll-mt-24 tile p-5 sm:p-7">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.checksTitle') }}</h2>
                    <p class="mt-2 text-sm text-ink-2 max-w-3xl">{{ t('docs.checksDesc', { limit: rateLimitFor('/ssl/{domain}') }) }}</p>
                    <div class="mt-6 space-y-6">
                        <div v-for="check in checks" :key="check.kind">
                            <h3 class="flex flex-wrap items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                                <span class="pill bg-ok-tint text-ok-text">GET</span>/{{ check.kind }}/{domain}
                            </h3>
                            <p class="mt-2 flex items-start gap-2 text-sm text-ink-2">
                                <AppIcon :name="check.icon" :size="16" class="mt-0.5 text-subtle" />{{ t(`docs.checks.${check.kind}`) }}
                            </p>
                            <pre class="code-block mt-3" dir="ltr">{{ checkExamples[check.kind] }}</pre>
                        </div>
                    </div>
                </section>

                <section id="lookalikes" v-reveal class="scroll-mt-24 tile p-5 sm:p-7 space-y-5">
                    <h2 class="flex flex-wrap items-center gap-3 font-mono text-base font-semibold" dir="ltr">
                        <span class="pill bg-ok-tint text-ok-text">GET</span>/lookalikes/{domain}
                        <span class="pill bg-fill text-muted font-sans">{{ rateLimitFor('/lookalikes/{domain}') }} {{ t('docs.perMinute') }}</span>
                    </h2>
                    <p class="text-sm text-ink-2">{{ t('docs.lookalikesDesc') }}</p>
                    <pre class="code-block" dir="ltr">{{ lookalikeResponse }}</pre>
                </section>

                <section id="errors" v-reveal class="scroll-mt-24 tile p-5 sm:p-7">
                    <h2 class="font-display text-2xl font-bold">{{ t('docs.errors') }}</h2>
                    <p class="mt-3 text-sm text-ink-2">{{ t('docs.errorsText') }}</p>
                    <pre class="code-block mt-3" dir="ltr">{ "message": "…", "code": "invalid_domain" }</pre>
                    <table class="mt-4 w-full text-sm">
                        <tbody>
                            <tr v-for="[status, code] in errorCodes" :key="code" class="border-b border-line last:border-0 align-top">
                                <td class="py-2.5 pe-4 font-mono text-bad-text whitespace-nowrap">{{ status }}</td>
                                <td class="py-2.5 pe-4 font-mono text-xs pt-3" dir="ltr">{{ code }}</td>
                                <td class="py-2.5 text-ink-2">{{ t(`docs.errorCodes.${code}`) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>
        </div>
    </div>
</template>
