<?php

namespace Tests\Unit;

use App\Services\Edge\NginxConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NginxConfigTest extends TestCase
{
    private function host(array $overrides = []): array
    {
        return $overrides + [
            'host' => 'www.example.com', 'epoch' => 3, 'origins' => ['198.51.100.10', '2001:db8::5'], 'scheme' => 'https', 'port' => null,
            'origin_host' => null, 'tls_verify' => false, 'force_https' => true, 'cache' => true, 'cache_ttl' => 600, 'cert' => 7,
        ];
    }

    public function test_a_site_with_a_certificate_and_cache(): void
    {
        $conf = NginxConfig::render([$this->host()]);
        $this->assertStringContainsString('listen 80 default_server;', $conf);
        $this->assertStringContainsString('return 200 "cdn-ok\n";', $conf);
        $this->assertStringContainsString('server_name www.example.com;', $conf);
        $this->assertStringContainsString('server 198.51.100.10:443 max_fails=2', $conf);
        $this->assertStringContainsString('server [2001:db8::5]:443 max_fails=2', $conf);
        $this->assertStringContainsString('listen 443 ssl http2;', $conf);
        $this->assertStringContainsString('ssl_certificate /etc/nginx/cdn/certs/7.crt;', $conf);
        $this->assertStringContainsString('ssl_certificate_key /etc/nginx/cdn/certs/7.key;', $conf);
        $this->assertStringContainsString('set $cdn_epoch "3";', $conf);
        $this->assertStringContainsString('return 301 https://$host$request_uri;', $conf);
        $this->assertStringContainsString('proxy_pass https://cdn_'.substr(md5('www.example.com'), 0, 12).';', $conf);
        $this->assertStringContainsString('proxy_set_header Host $host;', $conf);
        $this->assertStringContainsString('proxy_cache_key "$cdn_epoch|$scheme|$host|$request_uri";', $conf);
        $this->assertStringContainsString('proxy_cache_valid 200 301 308 600s;', $conf);
        $this->assertStringNotContainsString('proxy_ssl_verify on', $conf);
        $this->assertSame(substr_count($conf, '{'), substr_count($conf, '}'));
    }

    public function test_plain_http_origin_without_certificate_or_cache(): void
    {
        $conf = NginxConfig::render([$this->host(['scheme' => 'http', 'cert' => null, 'cache' => false, 'port' => 8080, 'origin_host' => 'backend.example.net'])]);
        $this->assertStringContainsString('server 198.51.100.10:8080', $conf);
        $this->assertStringContainsString('proxy_set_header Host backend.example.net;', $conf);
        $this->assertStringNotContainsString('listen 443', $conf);
        $this->assertStringNotContainsString('return 301', $conf);
        $this->assertStringNotContainsString('proxy_cache ', $conf);
        $this->assertStringNotContainsString('proxy_ssl_', $conf);
    }

    public function test_a_host_name_origin_is_resolved_at_request_time(): void
    {
        $conf = NginxConfig::render([$this->host(['origins' => ['Origin.Example.net.'], 'tls_verify' => true])]);
        $this->assertStringContainsString('set $cdn_origin "origin.example.net:443";', $conf);
        $this->assertStringContainsString('proxy_pass https://$cdn_origin;', $conf);
        $this->assertStringNotContainsString('upstream cdn_', $conf);
        $this->assertStringContainsString('proxy_ssl_verify on;', $conf);
    }

    /** @return list<array{array<string, mixed>}> */
    public static function hostile(): array
    {
        return [
            [['host' => 'www.example.com; return 200']],
            [['host' => "www.example.com\n}"]],
            [['host' => 'a_b.example.com']],
            [['origins' => ['198.51.100.10; } server {']]],
            [['origins' => ['$host']]],
            [['origins' => []]],
            [['origin_host' => 'x"; proxy_pass http://evil']],
            [['port' => 70000]],
        ];
    }

    #[DataProvider('hostile')]
    public function test_values_that_could_break_out_of_the_configuration_are_refused(array $overrides): void
    {
        $this->expectException(InvalidArgumentException::class);
        NginxConfig::render([$this->host($overrides)]);
    }

    public function test_cache_key_hash_matches_the_nginx_key(): void
    {
        $this->assertSame(md5('3|https|www.example.com|/a.css?v=1'), NginxConfig::cacheKeyHash(3, 'https', 'WWW.example.com', '/a.css?v=1'));
    }
}
