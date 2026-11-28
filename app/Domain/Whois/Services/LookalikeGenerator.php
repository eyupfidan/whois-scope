<?php

namespace App\Domain\Whois\Services;

/**
 * Generates typo-squatting / look-alike variants of a domain name
 * (the same families tools like dnstwist use), labelled by kind.
 */
class LookalikeGenerator
{
    /** Second-level labels that sit under a ccTLD as part of the public suffix (example.com.tr). */
    private const SECOND_LEVEL = ['com', 'net', 'org', 'gov', 'edu', 'co', 'ac', 'biz', 'info', 'gen', 'web', 'k12', 'bel', 'ltd', 'plc', 'me'];

    private const KEYBOARD = [
        'q' => 'wa', 'w' => 'qeas', 'e' => 'wrsd', 'r' => 'etdf', 't' => 'ryfg', 'y' => 'tugh', 'u' => 'yihj', 'i' => 'uojk', 'o' => 'ipkl', 'p' => 'ol',
        'a' => 'qwsz', 's' => 'awedxz', 'd' => 'serfcx', 'f' => 'drtgvc', 'g' => 'ftyhbv', 'h' => 'gyujnb', 'j' => 'huikmn', 'k' => 'jiolm', 'l' => 'kop',
        'z' => 'asx', 'x' => 'zsdc', 'c' => 'xdfv', 'v' => 'cfgb', 'b' => 'vghn', 'n' => 'bhjm', 'm' => 'njk',
        '1' => '2q', '2' => '13w', '3' => '24e', '4' => '35r', '5' => '46t', '6' => '57y', '7' => '68u', '8' => '79i', '9' => '80o', '0' => '9p',
    ];

    private const HOMOGLYPHS = [
        'o' => ['0'], '0' => ['o'], 'l' => ['1', 'i'], 'i' => ['1', 'l'], '1' => ['l', 'i'],
        'm' => ['rn', 'nn'], 'w' => ['vv'], 'e' => ['3'], 'a' => ['4'], 's' => ['5'], 'g' => ['q'], 'q' => ['g'], 'b' => ['d'], 'd' => ['b', 'cl'], 'u' => ['v'], 'v' => ['u'],
    ];

    private const SEQUENCE_HOMOGLYPHS = ['rn' => 'm', 'vv' => 'w', 'cl' => 'd', 'nn' => 'm'];

    private const TLD_SWAPS = ['com', 'net', 'org', 'co', 'io', 'app', 'dev', 'ai', 'xyz', 'info', 'online', 'site', 'shop', 'cm', 'om', 'con'];

    /**
     * @return list<array{domain: string, kind: string}>
     */
    public function generate(string $domain, int $limit = 80): array
    {
        [$name, $suffix] = $this->split(strtolower($domain));

        if ($name === '' || $suffix === '') {
            return [];
        }

        $byKind = [
            'omission' => $this->omission($name),
            'transposition' => $this->transposition($name),
            'homoglyph' => $this->homoglyph($name),
            'replacement' => $this->replacement($name),
            'repetition' => $this->repetition($name),
            'hyphenation' => $this->hyphenation($name),
            'addition' => $this->addition($name),
            'tld' => [],
        ];

        $variants = [];
        foreach ($byKind as $kind => $names) {
            foreach (array_unique($names) as $candidate) {
                if ($candidate !== $name && $this->validLabel($candidate)) {
                    $variants[$kind][] = "{$candidate}.{$suffix}";
                }
            }
        }

        foreach (self::TLD_SWAPS as $tld) {
            if ($tld !== $suffix) {
                $variants['tld'][] = "{$name}.{$tld}";
            }
        }

        // Interleave kinds so a limit keeps a mix instead of only the first family.
        $result = [];
        $seen = [strtolower($domain) => true];
        $queues = array_map(fn (array $list): array => array_values($list), $variants);

        while (count($result) < $limit && array_filter($queues) !== []) {
            foreach ($queues as $kind => &$queue) {
                $candidate = array_shift($queue);

                if ($candidate !== null && ! isset($seen[$candidate])) {
                    $seen[$candidate] = true;
                    $result[] = ['domain' => $candidate, 'kind' => $kind];

                    if (count($result) >= $limit) {
                        break 2;
                    }
                }
            }
            unset($queue);
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: string} [registrable label, public suffix]
     */
    public function split(string $domain): array
    {
        $labels = explode('.', trim($domain, '.'));

        if (count($labels) < 2) {
            return ['', ''];
        }

        $tld = array_pop($labels);
        $suffix = $tld;

        if (strlen($tld) === 2 && count($labels) >= 2 && in_array(end($labels), self::SECOND_LEVEL, true)) {
            $suffix = array_pop($labels).'.'.$tld;
        }

        return [(string) array_pop($labels), $suffix];
    }

    /** @return list<string> */
    private function omission(string $name): array
    {
        $out = [];
        for ($i = 0, $n = strlen($name); $i < $n; $i++) {
            $out[] = substr($name, 0, $i).substr($name, $i + 1);
        }

        return $out;
    }

    /** @return list<string> */
    private function transposition(string $name): array
    {
        $out = [];
        for ($i = 0, $n = strlen($name) - 1; $i < $n; $i++) {
            if ($name[$i] !== $name[$i + 1]) {
                $out[] = substr($name, 0, $i).$name[$i + 1].$name[$i].substr($name, $i + 2);
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function repetition(string $name): array
    {
        $out = [];
        for ($i = 0, $n = strlen($name); $i < $n; $i++) {
            if (ctype_alnum($name[$i])) {
                $out[] = substr($name, 0, $i).$name[$i].substr($name, $i);
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function replacement(string $name): array
    {
        $out = [];
        for ($i = 0, $n = strlen($name); $i < $n; $i++) {
            foreach (str_split(self::KEYBOARD[$name[$i]] ?? '') as $key) {
                if ($key !== '') {
                    $out[] = substr($name, 0, $i).$key.substr($name, $i + 1);
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function homoglyph(string $name): array
    {
        $out = [];
        for ($i = 0, $n = strlen($name); $i < $n; $i++) {
            foreach (self::HOMOGLYPHS[$name[$i]] ?? [] as $glyph) {
                $out[] = substr($name, 0, $i).$glyph.substr($name, $i + 1);
            }
        }

        foreach (self::SEQUENCE_HOMOGLYPHS as $sequence => $glyph) {
            $offset = 0;
            while (($pos = strpos($name, $sequence, $offset)) !== false) {
                $out[] = substr($name, 0, $pos).$glyph.substr($name, $pos + strlen($sequence));
                $offset = $pos + 1;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function hyphenation(string $name): array
    {
        $out = [];
        for ($i = 1, $n = strlen($name); $i < $n; $i++) {
            if ($name[$i - 1] !== '-' && $name[$i] !== '-') {
                $out[] = substr($name, 0, $i).'-'.substr($name, $i);
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function addition(string $name): array
    {
        $out = ["www{$name}", "{$name}s", "my{$name}", "{$name}app", "{$name}-login", "{$name}-secure", "{$name}-support"];
        foreach (str_split('abcdefghijklmnopqrstuvwxyz') as $char) {
            $out[] = $name.$char;
        }

        return $out;
    }

    private function validLabel(string $label): bool
    {
        return strlen($label) >= 1 && strlen($label) <= 63
            && preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label) === 1
            && ! str_contains(substr($label, 2, 2), '--');
    }
}
