<?php

namespace Tests\Unit;

use App\Support\Validate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValidateTest extends TestCase
{
    public function test_domains(): void
    {
        $this->assertTrue(Validate::domain('example.com'));
        $this->assertTrue(Validate::domain('sub.example.co.uk'));
        foreach (['example', 'exa mple.com', 'example.com.', '-a.com', 'a_b.com', "a.com\n", 'a.com;', 'EXAMPLE.com'] as $bad) {
            $this->assertFalse(Validate::domain($bad), $bad);
        }
    }

    public function test_record_names(): void
    {
        foreach (['@', '*', 'www', 'a.b', '_dmarc', '*.dev', '_sip._tcp'] as $ok) {
            $this->assertTrue(Validate::recordName($ok), $ok);
        }
        foreach (['', 'www.', 'a b', 'a;b', '*.', 'a..b', "a\nb", '{', "a'b"] as $bad) {
            $this->assertFalse(Validate::recordName($bad), $bad);
        }
    }

    /** @return list<array{string, string, bool}> */
    public static function contents(): array
    {
        return [
            ['A', '192.0.2.1', true], ['A', '2001:db8::1', false], ['A', "192.0.2.1'}) os.execute('x", false],
            ['AAAA', '2001:db8::1', true], ['AAAA', '192.0.2.1', false],
            ['CNAME', 'origin.example.net', true], ['CNAME', 'origin example', false], ['CNAME', 'a;b.example', false],
            ['MX', 'mail.example.com', true], ['TXT', 'v=spf1 -all', true], ['TXT', "a\nb", false],
            ['SRV', '10 5060 sip.example.com', true], ['SRV', 'sip.example.com', false],
            ['CAA', '0 issue "letsencrypt.org"', true], ['CAA', 'issue letsencrypt.org', false],
            ['PTR', 'x', false],
        ];
    }

    #[DataProvider('contents')]
    public function test_record_content(string $type, string $content, bool $valid): void
    {
        $this->assertSame($valid, Validate::recordContent($type, $content) === null);
    }

    public function test_fqdn(): void
    {
        $this->assertSame('example.com.', Validate::fqdn('@', 'example.com'));
        $this->assertSame('www.example.com.', Validate::fqdn('www', 'example.com'));
    }
}
