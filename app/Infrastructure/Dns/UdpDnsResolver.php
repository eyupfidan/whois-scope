<?php

namespace App\Infrastructure\Dns;

use RuntimeException;

/**
 * Minimal RFC 1035 stub resolver over UDP with a hard timeout.
 *
 * PHP's dns_get_record() has no timeout and can block for 30s+ on some
 * platforms when a name has no records of the requested type, which made
 * the DNS panel hang. This sends one query per type and parses the answer.
 */
class UdpDnsResolver
{
    public const TYPES = [
        'A' => 1,
        'NS' => 2,
        'CNAME' => 5,
        'SOA' => 6,
        'PTR' => 12,
        'MX' => 15,
        'TXT' => 16,
        'AAAA' => 28,
        'CAA' => 257,
    ];

    public function __construct(
        private readonly string $server,
        private readonly float $timeout = 2.0,
    ) {}

    public static function systemServer(string $fallback = '1.1.1.1'): string
    {
        $conf = @file_get_contents('/etc/resolv.conf');

        if (is_string($conf) && preg_match('/^\s*nameserver\s+([0-9.]+)\s*$/m', $conf, $matches)) {
            return $matches[1];
        }

        return $fallback;
    }

    public const RCODE_NOERROR = 0;

    public const RCODE_NXDOMAIN = 3;

    /**
     * @return list<array<string, mixed>>
     */
    public function query(string $name, string $type): array
    {
        return $this->lookup($name, $type)['records'];
    }

    /**
     * Same as query(), but also returns the response code so callers can
     * tell "name does not exist" (NXDOMAIN) from "no records of this type".
     *
     * @return array{rcode: int, records: list<array<string, mixed>>}
     */
    public function lookup(string $name, string $type): array
    {
        $typeCode = self::TYPES[$type] ?? throw new RuntimeException("Unsupported type {$type}");
        [$id, $packet] = $this->buildPacket($name, $typeCode);

        $response = $this->exchange('udp', $packet);
        $flags = unpack('n', substr($response, 2, 2))[1] ?? 0;

        if ($flags & 0x0200) {
            // Truncated: retry over TCP, which carries a 2-byte length prefix.
            $tcp = $this->exchange('tcp', pack('n', strlen($packet)).$packet);
            $response = substr($tcp, 2);
        }

        return $this->parse($response, $id, $typeCode);
    }

    /**
     * Sends many UDP queries at once and waits for all answers together,
     * so a batch costs roughly one round trip instead of one per query.
     * Queries that time out or fail come back as null.
     *
     * @param  array<string|int, array{0: string, 1: string}>  $queries  key => [name, type]
     * @return array<string|int, array{rcode: int, records: list<array<string, mixed>>}|null>
     */
    public function lookupMany(array $queries): array
    {
        $results = array_fill_keys(array_keys($queries), null);
        $pending = [];

        foreach ($queries as $key => [$name, $type]) {
            $typeCode = self::TYPES[$type] ?? throw new RuntimeException("Unsupported type {$type}");
            [$id, $packet] = $this->buildPacket($name, $typeCode);
            $socket = @stream_socket_client("udp://{$this->server}:53", $errno, $errstr, $this->timeout);

            if (! $socket) {
                continue;
            }

            stream_set_blocking($socket, false);
            fwrite($socket, $packet);
            $pending[(int) $socket] = ['key' => $key, 'socket' => $socket, 'id' => $id, 'type' => $typeCode];
        }

        $deadline = microtime(true) + $this->timeout;

        while ($pending !== [] && ($remaining = $deadline - microtime(true)) > 0) {
            $read = array_column($pending, 'socket');
            $write = $except = null;

            if (@stream_select($read, $write, $except, (int) $remaining, (int) (fmod($remaining, 1) * 1_000_000)) < 1) {
                break;
            }

            foreach ($read as $socket) {
                $entry = $pending[(int) $socket];
                $response = fread($socket, 65535);

                try {
                    if (is_string($response) && $response !== '') {
                        $flags = unpack('n', substr($response, 2, 2))[1] ?? 0;

                        // Truncated answers (e.g. many TXT records) are re-asked over TCP.
                        $results[$entry['key']] = ($flags & 0x0200)
                            ? $this->lookup(...$queries[$entry['key']])
                            : $this->parse($response, $entry['id'], $entry['type']);
                    }
                } catch (\Throwable) {
                    // Leave as null; the caller treats it as unknown.
                }

                fclose($socket);
                unset($pending[(int) $socket]);
            }
        }

        foreach ($pending as $entry) {
            fclose($entry['socket']);
        }

        return $results;
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function buildPacket(string $name, int $typeCode): array
    {
        $id = random_int(0, 0xFFFF);

        // One question plus an EDNS0 OPT record advertising a 4096-byte UDP payload.
        return [$id, pack('nnnnnn', $id, 0x0100, 1, 0, 0, 1)
            .$this->encodeName($name).pack('nn', $typeCode, 1)
            ."\0".pack('nnNn', 41, 4096, 0, 0)];
    }

    private function exchange(string $transport, string $packet): string
    {
        $socket = @stream_socket_client("{$transport}://{$this->server}:53", $errno, $errstr, $this->timeout);

        if (! $socket) {
            throw new RuntimeException("DNS socket failed: {$errstr}");
        }

        try {
            stream_set_timeout($socket, (int) $this->timeout, (int) (fmod($this->timeout, 1) * 1_000_000));
            fwrite($socket, $packet);

            if ($transport === 'udp') {
                $response = fread($socket, 65535);
            } else {
                $response = '';
                $expected = null;

                while (! feof($socket)) {
                    $chunk = fread($socket, 8192);

                    if ($chunk === false || $chunk === '' || stream_get_meta_data($socket)['timed_out']) {
                        break;
                    }

                    $response .= $chunk;
                    $expected ??= strlen($response) >= 2 ? unpack('n', $response)[1] + 2 : null;

                    if ($expected !== null && strlen($response) >= $expected) {
                        break;
                    }
                }
            }

            if ($response === false || $response === '' || stream_get_meta_data($socket)['timed_out']) {
                throw new RuntimeException('DNS query timed out');
            }

            return $response;
        } finally {
            fclose($socket);
        }
    }

    /**
     * @return array{rcode: int, records: list<array<string, mixed>>}
     */
    private function parse(string $data, int $id, int $typeCode): array
    {
        if (strlen($data) < 12) {
            throw new RuntimeException('Truncated DNS header');
        }

        $header = unpack('nid/nflags/nqd/nan/nns/nar', substr($data, 0, 12));

        if ($header['id'] !== $id) {
            throw new RuntimeException('DNS response id mismatch');
        }

        $offset = 12;

        for ($i = 0; $i < $header['qd']; $i++) {
            $this->readName($data, $offset);
            $offset += 4;
        }

        $records = [];

        for ($i = 0; $i < $header['an']; $i++) {
            $this->readName($data, $offset);
            $meta = unpack('ntype/nclass/Nttl/nlength', substr($data, $offset, 10));
            $offset += 10;
            $rdataOffset = $offset;
            $offset += $meta['length'];

            if ($meta['type'] !== $typeCode) {
                continue; // e.g. CNAME chain entries when asking for A
            }

            $records[] = ['ttl' => $meta['ttl']] + $this->decodeRdata($data, $rdataOffset, $meta['length'], $meta['type']);
        }

        return ['rcode' => $header['flags'] & 0x000F, 'records' => $records];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeRdata(string $data, int $offset, int $length, int $type): array
    {
        $rdata = substr($data, $offset, $length);

        switch ($type) {
            case 1:
                return ['value' => inet_ntop($rdata)];
            case 28:
                return ['value' => inet_ntop($rdata)];
            case 2:
            case 5:
            case 12:
                $o = $offset;

                return ['value' => $this->readName($data, $o)];
            case 15:
                $o = $offset + 2;

                return ['value' => $this->readName($data, $o), 'priority' => unpack('n', $rdata)[1]];
            case 16:
                $text = '';
                $p = 0;
                while ($p < $length) {
                    $len = ord($rdata[$p]);
                    $text .= substr($rdata, $p + 1, $len);
                    $p += $len + 1;
                }

                return ['value' => $text];
            case 6:
                $o = $offset;
                $mname = $this->readName($data, $o);
                $rname = $this->readName($data, $o);
                $n = unpack('Nserial/Nrefresh/Nretry/Nexpire/Nminimum', substr($data, $o, 20));

                return ['value' => $mname, 'rname' => $rname] + $n;
            case 257:
                $flags = ord($rdata[0]);
                $tagLength = ord($rdata[1]);
                $tag = substr($rdata, 2, $tagLength);
                $value = substr($rdata, 2 + $tagLength);

                return ['value' => "{$flags} {$tag} \"{$value}\""];
        }

        return ['value' => bin2hex($rdata)];
    }

    private function readName(string $data, int &$offset): string
    {
        $labels = [];
        $jumped = false;
        $cursor = $offset;
        $guard = 0;

        while (true) {
            if ($cursor >= strlen($data) || ++$guard > 128) {
                throw new RuntimeException('Malformed DNS name');
            }

            $len = ord($data[$cursor]);

            if ($len === 0) {
                $cursor++;
                break;
            }

            if (($len & 0xC0) === 0xC0) {
                $pointer = ((($len & 0x3F) << 8) | ord($data[$cursor + 1]));

                if (! $jumped) {
                    $offset = $cursor + 2;
                }

                $jumped = true;
                $cursor = $pointer;

                continue;
            }

            $labels[] = substr($data, $cursor + 1, $len);
            $cursor += $len + 1;
        }

        if (! $jumped) {
            $offset = $cursor;
        }

        return strtolower(implode('.', $labels));
    }

    private function encodeName(string $name): string
    {
        $encoded = '';

        foreach (explode('.', trim($name, '.')) as $label) {
            $encoded .= chr(strlen($label)).$label;
        }

        return $encoded."\0";
    }
}
