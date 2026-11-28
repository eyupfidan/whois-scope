// Limits and cache times injected by the server (see App\Http\Support\PublicApiConfig).
const injected = typeof window !== 'undefined' ? window.apiConfig ?? {} : {};

export const apiConfig = {
    bulkLimit: injected.bulk_limit ?? 25,
    cacheTtl: injected.cache_ttl ?? { whois: 3600, dns: 300, diagnostics: 300, lookalikes: 3600 },
    endpoints: injected.endpoints ?? [],
};

export function rateLimitFor(path) {
    return apiConfig.endpoints.find((endpoint) => endpoint.path === path)?.rate_limit ?? null;
}
