<?php

namespace App\Domain\Whois\Services;

/**
 * Pulls registrar metadata that the generic parser does not expose
 * (IANA ID, abuse contact, registrar URL) out of raw WHOIS text.
 */
class RawWhoisDetailsExtractor
{
    /**
     * @return array{registrar_iana_id: ?string, abuse_email: ?string, abuse_phone: ?string, registrar_url: ?string}
     */
    public function extract(string $raw): array
    {
        return [
            'registrar_iana_id' => $this->match($raw, '/^[ \t]*Registrar IANA ID:[ \t]*(\d+)/mi'),
            'abuse_email' => $this->match($raw, '/^[ \t]*Registrar Abuse Contact Email:[ \t]*([^\s@]+@[^\s@]+)/mi'),
            'abuse_phone' => $this->match($raw, '/^[ \t]*Registrar Abuse Contact Phone:[ \t]*(\+?[\d.() -]{5,})/mi'),
            'registrar_url' => $this->normalizeUrl(
                $this->match($raw, '/^[ \t]*Registrar URL:[ \t]*(\S+)/mi'),
            ),
        ];
    }

    private function match(string $raw, string $pattern): ?string
    {
        if (! preg_match($pattern, $raw, $matches)) {
            return null;
        }

        $value = trim($matches[1]);

        return $value === '' ? null : $value;
    }

    private function normalizeUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}
