<?php

namespace Tests\Unit;

use App\Services\Dns\LuaRecord;
use App\Services\Dns\ZoneBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DnsBuilderTest extends TestCase
{
    private const NODES = [
        ['ipv4' => '192.0.2.10', 'ipv6' => '2001:db8::10', 'weight' => 100, 'priority' => 1],
        ['ipv4' => '192.0.2.20', 'ipv6' => null, 'weight' => 50, 'priority' => 2],
    ];

    private function site(array $overrides = []): array
    {
        return $overrides + ['domain' => 'example.com', 'steering' => 'geo', 'proxied_ttl' => 60, 'status' => 'active'];
    }

    private function record(string $name, string $type, string $content, bool $proxied = false, ?int $priority = null): array
    {
        return ['name' => $name, 'type' => $type, 'content' => $content, 'ttl' => 300, 'priority' => $priority, 'proxied' => $proxied];
    }

    public function test_geo_steering_picks_the_closest_healthy_node(): void
    {
        $code = LuaRecord::code('A', 'geo', 'www.example.com.', [['ip' => '192.0.2.10'], ['ip' => '192.0.2.20']]);
        $this->assertSame(
            "ifurlup('http://www.example.com/.cdn/health', {{'192.0.2.10','192.0.2.20'}}, {selector='pickclosest', stringmatch='cdn-ok'})",
            $code,
        );
    }

    public function test_failover_groups_nodes_by_priority(): void
    {
        $code = LuaRecord::code('A', 'failover', 'example.com', [
            ['ip' => '192.0.2.30', 'priority' => 2], ['ip' => '192.0.2.10', 'priority' => 1], ['ip' => '192.0.2.11', 'priority' => 1],
        ]);
        $this->assertStringContainsString("{{'192.0.2.10','192.0.2.11'},{'192.0.2.30'}}", $code);
        $this->assertStringContainsString("selector='all'", $code);
    }

    public function test_weighted_steering_is_a_full_lua_chunk(): void
    {
        $code = LuaRecord::code('A', 'weighted', 'example.com', [['ip' => '192.0.2.10', 'weight' => 100], ['ip' => '192.0.2.20', 'weight' => 50]]);
        $this->assertStringStartsWith(';local up=ifurlup(', $code);
        $this->assertStringContainsString("local w={['192.0.2.10']=100,['192.0.2.20']=50}", $code);
        $this->assertStringEndsWith('return pickwrandom(t)', $code);
    }

    public function test_nothing_but_addresses_reaches_the_lua_code(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LuaRecord::code('A', 'geo', 'example.com', [['ip' => "192.0.2.1'}) os.exit() --"]]);
    }

    public function test_address_family_is_enforced(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LuaRecord::code('AAAA', 'geo', 'example.com', [['ip' => '192.0.2.1']]);
    }

    public function test_long_code_is_split_into_strings_of_at_most_255_bytes(): void
    {
        $nodes = array_map(fn ($i) => ['ip' => "192.0.2.{$i}"], range(1, 60));
        $content = LuaRecord::content('A', LuaRecord::code('A', 'geo', 'example.com', $nodes));
        $this->assertStringStartsWith('A "ifurlup(', $content);
        preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $content, $m);
        $this->assertGreaterThan(1, count($m[1]));
        foreach ($m[1] as $chunk) {
            $this->assertLessThanOrEqual(255, strlen($chunk));
        }
        $this->assertSame(LuaRecord::code('A', 'geo', 'example.com', $nodes), implode('', $m[1]));
    }

    public function test_proxied_names_become_lua_records_and_the_rest_is_published_as_entered(): void
    {
        $sets = ZoneBuilder::build($this->site(), [
            $this->record('www', 'A', '198.51.100.10', true),
            $this->record('www', 'A', '198.51.100.11', true),
            $this->record('@', 'CNAME', 'origin.example.net', true),
            $this->record('direct', 'A', '198.51.100.12'),
            $this->record('@', 'MX', 'Mail.Example.com', priority: 10),
            $this->record('@', 'TXT', 'v=spf1 "quoted" -all'),
            $this->record('_sip._tcp', 'SRV', '10 5060 sip.example.com', priority: 5),
            $this->record('blog', 'CNAME', 'pages.example.net'),
        ], self::NODES);

        $this->assertEqualsCanonicalizing(['example.com.|LUA', 'example.com.|MX', 'example.com.|TXT', '_sip._tcp.example.com.|SRV',
            'blog.example.com.|CNAME', 'direct.example.com.|A', 'www.example.com.|LUA'], array_keys($sets));
        $www = $sets['www.example.com.|LUA'];
        $this->assertSame(60, $www['ttl']);
        $this->assertCount(2, $www['records']);
        $this->assertStringStartsWith('A "ifurlup(', $www['records'][0]);
        $this->assertStringContainsString("{{'192.0.2.10','192.0.2.20'}}", $www['records'][0]);
        $this->assertStringStartsWith('AAAA "ifurlup(', $www['records'][1]);
        $this->assertStringContainsString("{{'2001:db8::10'}}", $www['records'][1]);
        $this->assertStringNotContainsString('198.51.100', implode($www['records'])); // the origin stays hidden

        $this->assertSame(['198.51.100.12'], $sets['direct.example.com.|A']['records']);
        $this->assertSame(['10 mail.example.com.'], $sets['example.com.|MX']['records']);
        $this->assertSame(['"v=spf1 \"quoted\" -all"'], $sets['example.com.|TXT']['records']);
        $this->assertSame(['5 10 5060 sip.example.com.'], $sets['_sip._tcp.example.com.|SRV']['records']);
        $this->assertSame(['pages.example.net.'], $sets['blog.example.com.|CNAME']['records']);
    }

    public function test_a_paused_site_or_one_without_nodes_is_served_dns_only(): void
    {
        $records = [$this->record('www', 'A', '198.51.100.10', true), $this->record('@', 'CNAME', 'origin.example.net', true)];
        foreach ([ZoneBuilder::build($this->site(['status' => 'paused']), $records, self::NODES), ZoneBuilder::build($this->site(), $records, [])] as $sets) {
            $this->assertSame(['www.example.com.|A'], array_keys($sets)); // the apex CNAME cannot be published
            $this->assertSame(['198.51.100.10'], $sets['www.example.com.|A']['records']);
        }
    }
}
