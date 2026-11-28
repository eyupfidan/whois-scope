<?php

namespace App\Infrastructure\Diagnostics;

use App\Infrastructure\Dns\UdpDnsResolver;

/**
 * Reads a domain's mail-related DNS records and grades them: MX, SPF,
 * DMARC, DKIM (common selectors only — real selectors are not
 * discoverable), MTA-STS, TLS-RPT and BIMI.
 */
class EmailSecurityAnalyzer
{
    /** Selectors used by the big mail providers; a hit proves DKIM is set up, a miss proves nothing. */
    private const DKIM_SELECTORS = ['google', 'selector1', 'selector2', 'default', 'k1', 's1', 's2', 'dkim', 'mail', 'smtp', 'mxvault', 'zoho'];

    public function __construct(
        private readonly UdpDnsResolver $resolver,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function analyze(string $domain): array
    {
        $queries = [
            'mx' => [$domain, 'MX'],
            'txt' => [$domain, 'TXT'],
            'dmarc' => ["_dmarc.{$domain}", 'TXT'],
            'mta_sts' => ["_mta-sts.{$domain}", 'TXT'],
            'tls_rpt' => ["_smtp._tls.{$domain}", 'TXT'],
            'bimi' => ["default._bimi.{$domain}", 'TXT'],
        ];

        foreach (self::DKIM_SELECTORS as $selector) {
            $queries["dkim:{$selector}"] = ["{$selector}._domainkey.{$domain}", 'TXT'];
        }

        // A selector nobody would use: if it answers too, the domain has a wildcard and hits mean nothing.
        $queries['dkim:__probe'] = ['wsc'.bin2hex(random_bytes(4))."._domainkey.{$domain}", 'TXT'];

        $answers = $this->resolver->lookupMany($queries);
        $txt = fn (string $key): array => array_map('strval', array_column($answers[$key]['records'] ?? [], 'value'));

        $mx = $answers['mx']['records'] ?? [];
        usort($mx, fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);
        $nullMx = count($mx) === 1 && in_array($mx[0]['value'], ['', '.'], true);

        $spf = $this->analyzeSpf(array_values(array_filter($txt('txt'), fn (string $v): bool => stripos($v, 'v=spf1') === 0)));
        $dmarc = $this->analyzeDmarc(array_values(array_filter($txt('dmarc'), fn (string $v): bool => stripos($v, 'v=DMARC1') === 0)));

        // A key record counts only with a non-empty public key (an empty p= means revoked).
        $hasKey = function (string $key) use ($txt): bool {
            foreach ($txt($key) as $value) {
                if (preg_match('/(?:^|;)\s*p=([^;\s]+)/i', $value)) {
                    return true;
                }
            }

            return false;
        };

        $dkim = [];
        if (! $hasKey('dkim:__probe')) {
            foreach (self::DKIM_SELECTORS as $selector) {
                if ($hasKey("dkim:{$selector}")) {
                    $dkim[] = $selector;
                }
            }
        }

        $mtaSts = array_values(array_filter($txt('mta_sts'), fn (string $v): bool => stripos($v, 'v=STSv1') === 0))[0] ?? null;
        $tlsRpt = array_values(array_filter($txt('tls_rpt'), fn (string $v): bool => stripos($v, 'v=TLSRPTv1') === 0))[0] ?? null;
        $bimi = array_values(array_filter($txt('bimi'), fn (string $v): bool => stripos($v, 'v=BIMI1') === 0))[0] ?? null;

        return [
            'domain' => $domain,
            'accepts_mail' => $mx !== [] && ! $nullMx,
            'null_mx' => $nullMx,
            'mx' => array_map(fn (array $r): array => ['host' => $r['value'], 'priority' => $r['priority']], $nullMx ? [] : $mx),
            'spf' => $spf,
            'dmarc' => $dmarc,
            'dkim' => ['selectors_found' => $dkim, 'selectors_checked' => self::DKIM_SELECTORS],
            'mta_sts' => $mtaSts,
            'tls_rpt' => $tlsRpt,
            'bimi' => $bimi,
            'grade' => $this->grade($spf, $dmarc, $dkim, $nullMx, $mx !== []),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  list<string>  $records
     * @return array<string, mixed>
     */
    private function analyzeSpf(array $records): array
    {
        if ($records === []) {
            return ['record' => null, 'status' => 'missing', 'all' => null, 'lookups' => 0];
        }

        if (count($records) > 1) {
            return ['record' => implode(' | ', $records), 'status' => 'multiple', 'all' => null, 'lookups' => 0];
        }

        $record = $records[0];
        $all = preg_match('/(?:^|\s)([+\-~?]?)all(?:\s|$)/i', $record, $m) ? ($m[1] === '' ? '+' : $m[1]) : null;
        $redirect = preg_match('/(?:^|\s)redirect=/i', $record) === 1;

        // Mechanisms that cost a DNS lookup (RFC 7208 §4.6.4); nested includes are not followed.
        $lookups = preg_match_all('/(?:^|\s)[+\-~?]?(include:|a(?=[:\/\s]|$)|mx(?=[:\/\s]|$)|ptr|exists:|redirect=)/i', $record);

        $status = match (true) {
            $all === '+' => 'pass_all',
            $lookups > 10 => 'too_many_lookups',
            $all === '-' => 'strict',
            $all === '~' => 'soft',
            $all === '?' => 'neutral',
            $redirect => 'redirect',
            default => 'no_all',
        };

        return ['record' => $record, 'status' => $status, 'all' => $all, 'lookups' => $lookups];
    }

    /**
     * @param  list<string>  $records
     * @return array<string, mixed>
     */
    private function analyzeDmarc(array $records): array
    {
        if ($records === []) {
            return ['record' => null, 'status' => 'missing', 'policy' => null];
        }

        if (count($records) > 1) {
            return ['record' => implode(' | ', $records), 'status' => 'multiple', 'policy' => null];
        }

        $tags = [];
        foreach (explode(';', $records[0]) as $pair) {
            [$key, $value] = array_pad(array_map('trim', explode('=', $pair, 2)), 2, '');
            if ($key !== '') {
                $tags[strtolower($key)] = $value;
            }
        }

        $policy = strtolower($tags['p'] ?? '');
        $pct = isset($tags['pct']) ? (int) $tags['pct'] : 100;

        return [
            'record' => $records[0],
            'status' => match (true) {
                ! in_array($policy, ['none', 'quarantine', 'reject'], true) => 'invalid',
                $policy === 'none' => 'monitoring',
                $pct < 100 => 'partial',
                default => 'enforced',
            },
            'policy' => $policy ?: null,
            'subdomain_policy' => isset($tags['sp']) ? strtolower($tags['sp']) : null,
            'pct' => $pct,
            'reports' => isset($tags['rua']),
        ];
    }

    /**
     * A–F summary: SPF and an enforced DMARC policy matter most; DKIM is a bonus
     * since we can only find it under common selectors.
     *
     * @param  array<string, mixed>  $spf
     * @param  array<string, mixed>  $dmarc
     * @param  list<string>  $dkim
     */
    private function grade(array $spf, array $dmarc, array $dkim, bool $nullMx, bool $hasMx): string
    {
        $score = 0;
        $score += match ($spf['status']) {
            'strict' => 35, 'soft', 'redirect' => 28, 'neutral', 'no_all' => 12, default => 0,
        };
        $score += match ($dmarc['status']) {
            'enforced' => 45, 'partial' => 35, 'monitoring' => 18, default => 0,
        };
        $score += $dkim !== [] ? 20 : 0;

        // A domain that declares it sends no mail (null MX, SPF -all, DMARC reject) is fully protected.
        if ($nullMx && $spf['status'] === 'strict' && $dmarc['status'] === 'enforced') {
            return 'A';
        }

        if (! $hasMx && $spf['status'] === 'missing' && $dmarc['status'] === 'missing') {
            return 'F';
        }

        return match (true) {
            $score >= 85 => 'A', $score >= 65 => 'B', $score >= 45 => 'C', $score >= 25 => 'D', default => 'F',
        };
    }
}
