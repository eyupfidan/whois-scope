<p align="center">
  <img src="docs/readme-banner.png" alt="WhoisScope" width="100%">
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="License: MIT"></a>
  <img src="https://img.shields.io/badge/PHP-8.6-777BB4?logo=php&logoColor=white" alt="PHP 8.6">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white" alt="Vue 3">
</p>

<p align="center">
  Self-hosted WHOIS lookup service with a JSON API and a web interface.
</p>

---

WhoisScope queries WHOIS servers directly (falling back to RDAP), parses the response, and reports whether a domain is registered, available, or unknown, along with its registrar, dates, status codes, and name servers. Next to the registration record it checks DNS, the SSL certificate, the website, hosting, email security and look-alike domains. Results are cached and requests are rate-limited per IP.

<p align="center">
  <img src="docs/screenshots/home.png" alt="WhoisScope web interface" width="800">
</p>

## Features

**Lookups**
- Single and bulk lookups (up to 25 domains per request, processed concurrently)
- RDAP fallback: TLDs with no WHOIS server, or an unreachable one, are answered over RDAP via the IANA bootstrap registry
- TLDs missing from the bundled server list are resolved through IANA's root zone WHOIS (`whois.iana.org`) at query time
- Registrar IANA ID and abuse contact, EPP status codes explained with links to ICANN
- Domain age and expiry countdown, `.ics` expiry reminder, JSON/CSV export
- Shareable result URLs (`/{locale}/whois/{domain}`) and cache refresh (`?refresh=1`)

**Live checks**
- DNS records (A, AAAA, CNAME, MX, NS, TXT, SOA, CAA) through a timeout-bounded resolver
- SSL certificate: issuer, validity, covered names, protocol, chain, and why it is untrusted (expired, wrong host, self-signed, unknown issuer)
- Website: redirect chain with timings, HTTPS upgrade, server and security headers
- Hosting: reverse DNS, ASN, prefix, country and network operator for each address
- Email security: MX, SPF, DMARC, DKIM, MTA-STS, TLS-RPT and BIMI with an A–F grade
- Look-alike domains: up to 80 typo and look-alike variants checked over DNS, with website and mail flags
- Availability of the same name across popular extensions

SSL and website checks connect only to public addresses; domains that resolve to private, loopback or link-local addresses are refused (SSRF protection), and connections are pinned to the checked address.

**App**
- Web interface in 7 languages, built-in API reference at `/docs`, endpoint index at `/api/v1`
- Response caching and per-IP rate limiting

<p align="center">
  <img src="docs/screenshots/lookup-result.png" alt="Lookup result with SSL, website, hosting and email checks" width="800">
</p>

## Quick start

### Docker

```bash
docker compose up -d --build
```

The app is served at http://localhost:8000.

### Local development

Requirements: PHP 8.4+, Composer 2, Node.js 22+.

```bash
git clone https://github.com/eyupfidan/whois-scope.git
cd whois-scope
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
composer dev
```

`composer dev` starts the PHP server, queue listener, log viewer, and Vite together.

## API

Base URL: `/api/v1`. `GET /api/v1` returns the endpoint list with the current limits as JSON.

| Method | Path | Rate limit | Description |
|--------|------|------------|-------------|
| `GET` | `/whois/{domain}` | 20/min | WHOIS/RDAP record for one domain |
| `GET` | `/whois/{domain}?refresh=1` | 5/min | Same, bypassing the cache |
| `POST` | `/whois/bulk` | 3/min | Up to 25 domains per request |
| `GET` | `/dns/{domain}` | 20/min | DNS records |
| `GET` | `/ssl/{domain}` | 24/min (shared) | TLS certificate |
| `GET` | `/http/{domain}` | 24/min (shared) | Redirects, timing, security headers |
| `GET` | `/hosting/{domain}` | 24/min (shared) | Reverse DNS, ASN, network |
| `GET` | `/email/{domain}` | 24/min (shared) | SPF, DMARC, DKIM, MTA-STS, grade |
| `GET` | `/lookalikes/{domain}` | 3/min | Registered typo/look-alike domains |

Limits are per IP address. The four live checks share one budget. The WHOIS endpoints accept `format=summary` (default) or `format=full`.

```bash
curl "http://localhost:8000/api/v1/whois/google.com"
```

```json
{
  "data": {
    "domain": "google.com",
    "registration_status": "registered",
    "registrar": "MarkMonitor Inc.",
    "created_at": "1997-09-15T04:00:00+00:00",
    "expires_at": "2028-09-14T04:00:00+00:00",
    "states": ["client delete prohibited", "client transfer prohibited"]
  }
}
```

```bash
curl -X POST "http://localhost:8000/api/v1/whois/bulk" \
  -H "Content-Type: application/json" \
  -d '{"domains": ["google.com", "example.org"]}'
```

Errors return `{"message": "...", "code": "..."}` and never include stack traces:

| Status | Code | Cause |
|--------|------|-------|
| 422 | `invalid_domain` | Malformed domain name |
| 422 | `unsupported_tld` | The extension has neither WHOIS nor RDAP |
| 422 | `unsafe_target` | Live check refused: domain resolves to a private address |
| 404 | `not_found` | Unknown endpoint |
| 405 | `method_not_allowed` | Wrong HTTP method |
| 429 | `rate_limited` | Rate limit exceeded |
| 502 | `lookup_failed` | Registry unreachable |

The full reference is available in the running app at `/docs`.

<table>
  <tr>
    <td><img src="docs/screenshots/bulk-lookup.png" alt="Bulk lookup"></td>
    <td><img src="docs/screenshots/api-docs.png" alt="API reference"></td>
  </tr>
</table>

## Configuration

| Variable | Default | Description |
|----------|---------|-------------|
| `WHOIS_TIMEOUT` | `8` | Seconds to wait for a WHOIS response |
| `WHOIS_CONNECT_TIMEOUT` | `3` | Seconds to open the connection |
| `WHOIS_BULK_LIMIT` | `25` | Maximum domains per bulk request |
| `WHOIS_BULK_CONCURRENCY` | `5` | Parallel lookups in a bulk request |
| `WHOIS_CACHE_ENABLED` | `true` | Cache lookup results |
| `WHOIS_CACHE_TTL` | `3600` | WHOIS cache lifetime in seconds |
| `WHOIS_RATE_LIMIT` | `20` | Single lookups per minute per IP |
| `WHOIS_REFRESH_RATE_LIMIT` | `5` | Cache-bypassing lookups per minute per IP |
| `WHOIS_BULK_RATE_LIMIT` | `3` | Bulk requests per minute per IP |
| `WHOIS_DNS_RATE_LIMIT` | `20` | DNS lookups per minute per IP |
| `WHOIS_DIAGNOSTICS_RATE_LIMIT` | `24` | SSL/HTTP/hosting/email checks per minute per IP (shared) |
| `WHOIS_LOOKALIKE_RATE_LIMIT` | `3` | Look-alike scans per minute per IP |
| `WHOIS_DNS_RESOLVER` | system | DNS server for DNS and live checks (default: first `nameserver` in `/etc/resolv.conf`) |
| `WHOIS_DIAGNOSTICS_TIMEOUT` | `6` | Seconds for SSL and HTTP checks |

Custom WHOIS servers per TLD can be set in `config/whois.php` under `custom_servers`.

## Deployment

The Dockerfile builds a single Alpine-based image running Nginx and PHP-FPM. On start, the container generates `APP_KEY` if it is missing, caches config and routes, and runs migrations when `RUN_MIGRATIONS=true`.

**Database.** SQLite is used by default; mount `/var/www/html/database` and `/var/www/html/storage` as volumes to keep data. For PostgreSQL, set:

```env
DB_CONNECTION=pgsql
DB_URL=postgresql://user:password@host:5432/database
```

`DATABASE_URL` is accepted in place of `DB_URL`. The image includes the PostgreSQL driver by default; to build for MySQL instead, pass `--build-arg PHP_DB_EXTENSIONS=pdo_mysql`, or pass an empty value for SQLite only.

**Dokploy.** Create an application from this repository with the Dockerfile build type, expose container port 80, and set the environment variables above along with `APP_URL` and a persistent `APP_KEY`. Keep `APP_DEBUG=false` in production; the container logs a warning on start if it is enabled.

## Testing

```bash
php artisan test
```

## License

Released under the [MIT License](LICENSE).
