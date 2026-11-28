<?php

namespace Tests\Unit;

use App\Domain\Whois\Services\RawWhoisDetailsExtractor;
use PHPUnit\Framework\TestCase;

class RawWhoisDetailsExtractorTest extends TestCase
{
    public function test_extracts_registrar_details(): void
    {
        $raw = "Registrar URL: www.markmonitor.com\r\nRegistrar IANA ID: 292\r\n"
            ."Registrar Abuse Contact Email: abuse@example.com\r\nRegistrar Abuse Contact Phone: +1.2086851750\r\n";

        $details = (new RawWhoisDetailsExtractor)->extract($raw);

        $this->assertSame('292', $details['registrar_iana_id']);
        $this->assertSame('abuse@example.com', $details['abuse_email']);
        $this->assertSame('+1.2086851750', $details['abuse_phone']);
        $this->assertSame('https://www.markmonitor.com', $details['registrar_url']);
    }

    public function test_empty_values_do_not_bleed_into_next_line(): void
    {
        $details = (new RawWhoisDetailsExtractor)->extract("Registrar IANA ID:\nRegistrar Abuse Contact Email:\nfoo: bar@baz.com");

        $this->assertNull($details['registrar_iana_id']);
        $this->assertNull($details['abuse_email']);
    }
}
