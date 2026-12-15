<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\DnsRecord;
use App\Models\EdgeNode;
use App\Models\Provider;
use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EdgeTest extends TestCase
{
    /** @return array{0: string, 1: string} a self-signed certificate for the names and its key */
    public static function certificate(array $names, int $days = 30): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $conf = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n[ext]\nsubjectAltName=".implode(',', array_map(fn ($n) => "DNS:{$n}", $names))."\n");
        $csr = openssl_csr_new(['commonName' => $names[0]], $key, ['config' => $conf, 'digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, $days, ['config' => $conf, 'x509_extensions' => 'ext', 'digest_alg' => 'sha256']);
        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($key, $keyPem);
        unlink($conf);

        return [$certPem, $keyPem];
    }

    public function test_adding_a_node_shows_its_token_once_and_only_stores_a_hash(): void
    {
        $this->signIn('operator');
        $this->fakePowerDns();
        $this->get('/nodes/create')->assertRedirect('/providers/create');
        $this->post('/providers', ['name' => 'Cloud A', 'kind' => 'kubernetes', 'vendor' => 'Example'])->assertRedirect('/providers');
        $provider = Provider::query()->firstOrFail();
        $this->get('/nodes/create')->assertOk();

        $this->post('/nodes', ['provider_id' => $provider->id, 'name' => 'ams-1', 'ipv4' => '192.0.2.999', 'weight' => 100, 'priority' => 1, 'state' => 'active'])
            ->assertSessionHasErrors('ipv4');
        $response = $this->post('/nodes', ['provider_id' => $provider->id, 'name' => 'AMS-1', 'ipv4' => '192.0.2.10', 'ipv6' => '2001:db8::10',
            'weight' => 100, 'priority' => 1, 'state' => 'active']);
        $node = EdgeNode::query()->firstOrFail();
        $response->assertRedirect("/nodes/{$node->id}")->assertSessionHas('token');
        $token = session('token');
        $this->assertSame(hash('sha256', $token), $node->token_hash);
        $this->assertSame('ams-1', $node->name);
        $this->assertDatabaseMissing('audit_logs', ['meta' => $token]);

        $this->get("/nodes/{$node->id}")->assertOk()->assertSee($token)->assertSee('helm upgrade --install cdn-edge');
        $this->get("/nodes/{$node->id}")->assertOk()->assertDontSee($token); // shown once
        $this->get('/nodes')->assertOk()->assertSee('Waiting for agent');
        $this->get("/nodes/{$node->id}/edit")->assertOk();

        // a new token locks the old one out
        $this->post("/nodes/{$node->id}/token")->assertSessionHas('token');
        $this->postJson('/api/edge/v1/sync', [], ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
        $this->postJson('/api/edge/v1/sync', [], ['Authorization' => 'Bearer '.session('token')])->assertOk();

        $this->delete("/providers/{$provider->id}")->assertSessionHas('warn');
        $this->delete("/nodes/{$node->id}")->assertRedirect('/nodes');
        $this->delete("/providers/{$provider->id}")->assertSessionHas('ok');
    }

    public function test_the_edge_api_needs_a_valid_node_token(): void
    {
        $node = EdgeNode::factory()->make();
        $token = $node->issueToken();
        $node->save();
        $this->postJson('/api/edge/v1/sync')->assertUnauthorized();
        $this->postJson('/api/edge/v1/sync', [], ['Authorization' => 'Bearer '.str_repeat('x', 40)])->assertUnauthorized();
        $this->postJson('/api/edge/v1/sync', [], ['Authorization' => "Bearer {$token}"])->assertOk();
        $node->update(['state' => 'disabled']);
        $this->postJson('/api/edge/v1/sync', [], ['Authorization' => "Bearer {$token}"])->assertForbidden();
        $this->get('/api/edge/v1/sync')->assertStatus(405);
    }

    public function test_an_agent_gets_its_configuration_certificates_and_purges(): void
    {
        $node = EdgeNode::factory()->make();
        $token = $node->issueToken();
        $node->save();
        $auth = ['Authorization' => "Bearer {$token}"];

        $site = Site::factory()->create(['domain' => 'example.com', 'origin_scheme' => 'http', 'cache_ttl' => 120]);
        DnsRecord::factory()->create(['site_id' => $site->id, 'name' => 'www', 'content' => '198.51.100.10']);
        DnsRecord::factory()->create(['site_id' => $site->id, 'name' => 'direct', 'content' => '198.51.100.11', 'proxied' => false]);
        $paused = Site::factory()->create(['domain' => 'paused.example', 'status' => 'paused']);
        DnsRecord::factory()->create(['site_id' => $paused->id]);
        [$certPem, $keyPem] = self::certificate(['*.example.com']);
        $cert = new Certificate(['label' => 'wild', 'cert_pem' => $certPem, 'key_pem' => $keyPem, 'domains' => ['*.example.com'],
            'not_after' => now()->addDays(30), 'fingerprint' => str_repeat('a', 64)]);
        $site->certificates()->save($cert);
        $this->assertStringNotContainsString('PRIVATE KEY', DB::table('certificates')->value('key_pem')); // encrypted at rest

        $first = $this->postJson('/api/edge/v1/sync', ['agent_version' => '1.0', 'nginx_ok' => true], $auth)->assertOk()->json();
        $this->assertTrue($first['changed']);
        $this->assertStringContainsString('server_name www.example.com;', $first['nginx']);
        $this->assertStringContainsString('server 198.51.100.10:80 ', $first['nginx']);
        $this->assertStringContainsString("ssl_certificate /etc/nginx/cdn/certs/{$cert->id}.crt;", $first['nginx']);
        $this->assertStringNotContainsString('direct.example.com', $first['nginx']);
        $this->assertStringNotContainsString('paused.example', $first['nginx']);
        $this->assertSame($keyPem, $first['certs'][$cert->id]['key']);
        $this->assertSame([], $first['purge']);
        $node->refresh();
        $this->assertTrue($node->isOnline());
        $this->assertSame('online', $node->health());

        // up to date: no configuration and no keys travel again
        $second = $this->postJson('/api/edge/v1/sync', ['applied_version' => $first['version'], 'nginx_ok' => true], $auth)->json();
        $this->assertFalse($second['changed']);
        $this->assertNull($second['nginx']);
        $this->assertNull($second['certs']);

        // a purge of one URL reaches the node until it acknowledges it
        $this->signIn('operator');
        $this->post("/sites/{$site->id}/caching/purge", ['kind' => 'urls', 'urls' => 'https://evil.example/x'])->assertSessionHasErrors('urls');
        $this->post("/sites/{$site->id}/caching/purge", ['kind' => 'urls', 'urls' => "https://www.example.com/a.css?v=1\n"])->assertSessionHas('ok');
        $third = $this->postJson('/api/edge/v1/sync', ['applied_version' => $first['version']], $auth)->json();
        $this->assertCount(1, $third['purge']);
        $this->assertSame([md5('1|http|www.example.com|/a.css?v=1'), md5('1|https|www.example.com|/a.css?v=1')], $third['purge'][0]['keys']);
        $fourth = $this->postJson('/api/edge/v1/sync', ['applied_version' => $first['version'], 'purge_ack' => $third['purge'][0]['id']], $auth)->json();
        $this->assertSame([], $fourth['purge']);

        // purging everything changes the cache keys, and with them the configuration
        $this->post("/sites/{$site->id}/caching/purge", ['kind' => 'all'])->assertSessionHas('ok');
        $fifth = $this->postJson('/api/edge/v1/sync', ['applied_version' => $first['version']], $auth)->json();
        $this->assertTrue($fifth['changed']);
        $this->assertStringContainsString('set $cdn_epoch "2";', $fifth['nginx']);
        $this->get("/sites/{$site->id}/caching")->assertOk()->assertSee('Everything');

        // an agent that reports a broken configuration shows up as such
        $this->postJson('/api/edge/v1/sync', ['nginx_ok' => false, 'error' => 'nginx: [emerg] boom'], $auth)->assertOk();
        $this->assertSame('degraded', $node->fresh()->health());
        $this->get("/nodes/{$node->id}")->assertOk()->assertSee('nginx: [emerg] boom');
    }

    public function test_uploading_a_certificate(): void
    {
        $this->signIn('operator');
        $site = Site::factory()->create(['domain' => 'example.com']);
        DnsRecord::factory()->create(['site_id' => $site->id]);
        [$certPem, $keyPem] = self::certificate(['www.example.com', 'example.com', 'other.example.org']);
        [, $otherKey] = self::certificate(['www.example.com']);
        [$foreignCert, $foreignKey] = self::certificate(['www.example.org']);

        $post = fn (string $cert, string $key) => $this->post("/sites/{$site->id}/tls", ['label' => 'test', 'cert_pem' => $cert, 'key_pem' => $key]);
        $post('nonsense', $keyPem)->assertSessionHasErrors('cert_pem');
        $post($certPem, 'nonsense')->assertSessionHasErrors('key_pem');
        $post($certPem, $otherKey)->assertSessionHasErrors('key_pem');
        $post($foreignCert, $foreignKey)->assertSessionHasErrors('cert_pem');
        $this->assertDatabaseCount('certificates', 0);

        $post("junk before\n".$certPem."\njunk after; rm -rf /", $keyPem)->assertSessionHasNoErrors();
        $cert = Certificate::query()->firstOrFail();
        $this->assertSame(['www.example.com', 'example.com'], $cert->domains);
        $this->assertStringNotContainsString('junk', $cert->cert_pem);
        $this->assertTrue($cert->covers('www.example.com'));
        $this->assertFalse($cert->covers('a.b.example.com'));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'cert.uploaded', 'meta' => $keyPem]);

        $this->get("/sites/{$site->id}/tls")->assertOk()->assertSee('HTTPS · test')->assertDontSee(substr($keyPem, 40, 40));
        $this->put("/sites/{$site->id}/tls", ['origin_scheme' => 'https', 'origin_port' => 8443, 'origin_host' => 'Backend.Example.net', 'force_https' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame([8443, 'backend.example.net', true, false], [$site->fresh()->origin_port, $site->fresh()->origin_host, $site->fresh()->force_https, $site->fresh()->origin_tls_verify]);
        $this->put("/sites/{$site->id}/tls", ['origin_scheme' => 'https', 'origin_host' => 'x"; evil'])->assertSessionHasErrors('origin_host');

        $this->delete("/sites/{$site->id}/tls/{$cert->id}")->assertSessionHas('ok');
        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_cache_and_traffic_settings(): void
    {
        $this->signIn('operator');
        $this->fakePowerDns();
        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->put("/sites/{$site->id}/caching", ['cache_ttl' => 86400])->assertSessionHasNoErrors();
        $this->assertSame([false, 86400], [$site->fresh()->cache_enabled, $site->fresh()->cache_ttl]);
        $this->put("/sites/{$site->id}/traffic", ['steering' => 'weighted', 'proxied_ttl' => 30])->assertSessionHasNoErrors();
        $this->assertSame(['weighted', 30], [$site->fresh()->steering, $site->fresh()->proxied_ttl]);
        $this->put("/sites/{$site->id}/traffic", ['steering' => 'magic', 'proxied_ttl' => 30])->assertSessionHasErrors('steering');
        config(['cdn.powerdns.geoip' => false]);
        $this->put("/sites/{$site->id}/traffic", ['steering' => 'geo', 'proxied_ttl' => 30])->assertSessionHasErrors('steering');
        $this->get("/sites/{$site->id}/traffic")->assertOk()->assertSee('needs a GeoIP database');
    }
}
