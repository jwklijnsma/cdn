<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\EdgeNode;
use App\Models\Site;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiteDnsTest extends TestCase
{
    public function test_adding_a_website_creates_the_zone(): void
    {
        $this->signIn('operator');
        Http::fake([
            'pdns.test:8081/api/v1/servers/localhost/zones/example.com.' => Http::sequence()
                ->push(['error' => 'Could not find domain'], 404)->push(['rrsets' => []]),
            'pdns.test:8081/api/v1/servers/localhost/zones' => Http::response(['id' => 'example.com.'], 201),
        ]);

        $this->get('/sites/create')->assertOk()->assertSee('ns1.example.net');
        $this->post('/sites', ['domain' => 'Example.COM.'])->assertRedirect()->assertSessionMissing('warn');
        $site = Site::query()->where('domain', 'example.com')->firstOrFail();
        $this->assertNotNull($site->dns_synced_at);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->hasHeader('X-API-Key', 'test-key')
            && $r['name'] === 'example.com.' && $r['kind'] === 'Native' && $r['nameservers'] === ['ns1.example.net.', 'ns2.example.net.']);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PATCH');
    }

    public function test_invalid_and_duplicate_domains_are_refused(): void
    {
        $this->signIn();
        Site::factory()->create(['domain' => 'example.com']);
        foreach (['example.com', 'not a domain', 'localhost', 'exa_mple.com', "evil.com'; --"] as $domain) {
            $this->post('/sites', ['domain' => $domain])->assertSessionHasErrors('domain');
        }
        $this->assertDatabaseCount('sites', 1);
    }

    public function test_records_are_pushed_to_powerdns_and_proxied_names_become_lua_records(): void
    {
        $this->signIn('operator');
        $this->fakePowerDns();
        EdgeNode::factory()->create(['ipv4' => '192.0.2.10']);
        EdgeNode::factory()->create(['ipv4' => '192.0.2.20', 'state' => 'draining']);
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->post("/sites/{$site->id}/dns", ['name' => 'www.example.com', 'type' => 'a', 'content' => '198.51.100.10', 'ttl' => 300, 'proxied' => 1])
            ->assertSessionHas('ok')->assertSessionMissing('warn')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('dns_records', ['site_id' => $site->id, 'name' => 'www', 'type' => 'A', 'proxied' => true]);

        Http::assertSent(function (Request $r) {
            if ($r->method() !== 'PATCH') {
                return false;
            }
            $sets = collect($r['rrsets'])->keyBy(fn ($s) => $s['name'].'|'.$s['type']);
            // what PowerDNS had and the panel does not know is removed; SOA and NS are left alone
            $this->assertSame('DELETE', $sets['old.example.com.|A']['changetype']);
            $this->assertCount(2, $sets);
            $lua = $sets['www.example.com.|LUA'];
            $this->assertSame('REPLACE', $lua['changetype']);
            $this->assertSame(60, $lua['ttl']);
            $this->assertSame("A \"ifurlup('http://www.example.com/.cdn/health', {{'192.0.2.10'}}, {selector='pickclosest', stringmatch='cdn-ok'})\"",
                $lua['records'][0]['content']);

            return true;
        });

        $this->post("/sites/{$site->id}/dns", ['name' => '@', 'type' => 'MX', 'content' => 'mail.example.com.', 'ttl' => 3600, 'priority' => 10, 'proxied' => 1])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('dns_records', ['name' => '@', 'type' => 'MX', 'content' => 'mail.example.com', 'proxied' => false, 'priority' => 10]);
        $this->get("/sites/{$site->id}/dns")->assertOk()->assertSee('198.51.100.10')->assertSee('Proxied');
        $this->get("/sites/{$site->id}/traffic")->assertOk()->assertSee('pickclosest');
        $this->get("/sites/{$site->id}")->assertOk()->assertSee('www.example.com');
    }

    public function test_record_rules(): void
    {
        $this->signIn();
        $this->fakePowerDns();
        $site = Site::factory()->create(['domain' => 'example.com']);
        $post = fn (array $data) => $this->post("/sites/{$site->id}/dns", $data + ['ttl' => 300]);

        $post(['name' => 'www', 'type' => 'A', 'content' => 'not-an-ip'])->assertSessionHasErrors('content');
        $post(['name' => 'www', 'type' => 'A', 'content' => "192.0.2.1'}) os.execute('id') --"])->assertSessionHasErrors('content');
        $post(['name' => 'bad name', 'type' => 'A', 'content' => '192.0.2.1'])->assertSessionHasErrors('name');
        $post(['name' => '@', 'type' => 'NS', 'content' => 'ns.example.org'])->assertSessionHasErrors('content');
        $post(['name' => '@', 'type' => 'CNAME', 'content' => 'origin.example.net'])->assertSessionHasErrors('content');
        $post(['name' => '*', 'type' => 'A', 'content' => '192.0.2.1', 'proxied' => 1])->assertSessionHasErrors('content');
        $post(['name' => '@', 'type' => 'MX', 'content' => 'mail.example.com'])->assertSessionHasErrors('priority');
        $post(['name' => 'www', 'type' => 'PTR', 'content' => 'x'])->assertSessionHasErrors('type');
        $this->assertDatabaseCount('dns_records', 0);

        $post(['name' => 'www', 'type' => 'A', 'content' => '192.0.2.1', 'proxied' => 1])->assertSessionHasNoErrors();
        $post(['name' => 'www', 'type' => 'A', 'content' => '192.0.2.1'])->assertSessionHasErrors('content');       // duplicate
        $post(['name' => 'www', 'type' => 'CNAME', 'content' => 'x.example.net'])->assertSessionHasErrors('content'); // CNAME next to A
        // the proxy switch belongs to the name: a second address record follows the new choice
        $post(['name' => 'www', 'type' => 'A', 'content' => '192.0.2.2'])->assertSessionHasNoErrors();
        $this->assertSame([false, false], DnsRecord::query()->where('name', 'www')->pluck('proxied')->all());
    }

    public function test_editing_and_deleting_a_record_and_other_sites_records_are_out_of_reach(): void
    {
        $this->signIn();
        $this->fakePowerDns();
        $site = Site::factory()->create(['domain' => 'example.com']);
        $record = DnsRecord::factory()->create(['site_id' => $site->id, 'proxied' => false]);
        $foreign = DnsRecord::factory()->create();

        $this->put("/sites/{$site->id}/dns/{$record->id}", ['name' => 'www', 'type' => 'A', 'content' => '198.51.100.77', 'ttl' => 120])->assertSessionHasNoErrors();
        $this->assertSame('198.51.100.77', $record->fresh()->content);
        $this->put("/sites/{$site->id}/dns/{$foreign->id}", ['name' => 'www', 'type' => 'A', 'content' => '198.51.100.78', 'ttl' => 120])->assertNotFound();
        $this->delete("/sites/{$site->id}/dns/{$foreign->id}")->assertNotFound();
        $this->delete("/sites/{$site->id}/dns/{$record->id}")->assertSessionHas('ok');
        $this->assertDatabaseMissing('dns_records', ['id' => $record->id]);
        $this->assertDatabaseHas('dns_records', ['id' => $foreign->id]);
    }

    public function test_a_powerdns_outage_is_reported_and_does_not_lose_the_change(): void
    {
        $this->signIn();
        Http::fake(['pdns.test:8081/*' => Http::response(['error' => 'backend down'], 500)]);
        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->post("/sites/{$site->id}/dns", ['name' => 'www', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 300])
            ->assertSessionHas('ok')->assertSessionHas('warn');
        $this->assertDatabaseCount('dns_records', 1);
        $this->assertStringContainsString('500', $site->fresh()->dns_error);
        $this->get('/')->assertOk()->assertSee('Not synced');

        // the scheduler repairs it later
        $this->fakePowerDnsAfterOutage();
        $this->artisan('cdn:dns-sync')->assertSuccessful();
        $this->assertNull($site->fresh()->dns_error);
    }

    public function test_nothing_is_sent_when_powerdns_already_serves_the_zone(): void
    {
        $this->signIn();
        $site = Site::factory()->create(['domain' => 'example.com']);
        DnsRecord::factory()->create(['site_id' => $site->id, 'name' => 'txt', 'type' => 'TXT', 'content' => str_repeat('a', 300), 'proxied' => false]);
        Http::fake(['pdns.test:8081/*' => Http::response(['rrsets' => [
            ['name' => 'example.com.', 'type' => 'SOA', 'ttl' => 3600, 'records' => [['content' => 'x']]],
            // PowerDNS splits the long string at 255 bytes, the panel at 200: still the same record
            ['name' => 'txt.example.com.', 'type' => 'TXT', 'ttl' => 300, 'records' => [['content' => '"'.str_repeat('a', 255).'" "'.str_repeat('a', 45).'"']]],
        ]])]);
        $this->post("/sites/{$site->id}/dns/sync")->assertSessionHas('ok');
        Http::assertSentCount(1);
    }

    public function test_pausing_and_deleting_a_website(): void
    {
        $this->signIn();
        $this->fakePowerDns();
        EdgeNode::factory()->create();
        $site = Site::factory()->create(['domain' => 'example.com']);
        DnsRecord::factory()->create(['site_id' => $site->id]);

        $this->put("/sites/{$site->id}", ['status' => 'paused'])->assertSessionHas('ok');
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH'
            && collect($r['rrsets'])->contains(fn ($s) => $s['name'] === 'www.example.com.' && $s['type'] === 'A' && $s['records'][0]['content'] === '198.51.100.10'));

        $this->delete("/sites/{$site->id}", ['confirm' => 'wrong.example'])->assertSessionHasErrors('confirm');
        $this->delete("/sites/{$site->id}", ['confirm' => 'example.com'])->assertRedirect('/');
        $this->assertDatabaseCount('sites', 0);
        $this->assertDatabaseCount('dns_records', 0);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/zones/example.com.'));
    }

    private function fakePowerDnsAfterOutage(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->fakePowerDns();
    }
}
