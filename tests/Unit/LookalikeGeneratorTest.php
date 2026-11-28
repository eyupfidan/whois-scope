<?php

namespace Tests\Unit;

use App\Domain\Whois\Services\LookalikeGenerator;
use PHPUnit\Framework\TestCase;

class LookalikeGeneratorTest extends TestCase
{
    public function test_splits_registrable_name_from_public_suffix(): void
    {
        $generator = new LookalikeGenerator;

        $this->assertSame(['github', 'com'], $generator->split('github.com'));
        $this->assertSame(['example', 'com.tr'], $generator->split('shop.example.com.tr'));
        $this->assertSame(['turkiye', 'gov.tr'], $generator->split('turkiye.gov.tr'));
        $this->assertSame(['', ''], $generator->split('localhost'));
    }

    public function test_generates_classic_typo_families(): void
    {
        $domains = array_column((new LookalikeGenerator)->generate('github.com', 500), 'domain');

        $this->assertContains('gthub.com', $domains);    // omission
        $this->assertContains('igthub.com', $domains);   // transposition
        $this->assertContains('githhub.com', $domains);  // repetition
        $this->assertContains('g1thub.com', $domains);   // homoglyph
        $this->assertContains('git-hub.com', $domains);  // hyphenation
        $this->assertContains('github.net', $domains);   // tld swap
        $this->assertNotContains('github.com', $domains);
    }

    public function test_respects_limit_keeps_a_mix_and_only_valid_labels(): void
    {
        $variants = (new LookalikeGenerator)->generate('example.com', 40);

        $this->assertCount(40, $variants);
        $this->assertGreaterThanOrEqual(6, count(array_unique(array_column($variants, 'kind'))));

        foreach ($variants as $variant) {
            $this->assertMatchesRegularExpression('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.[a-z.]+$/', $variant['domain']);
        }
    }
}
