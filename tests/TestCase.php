<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function signIn(string $role = 'admin'): User
    {
        $user = User::factory()->role($role)->create();
        $this->actingAs($user);

        return $user;
    }

    /** A PowerDNS that knows no zones yet and accepts everything. */
    protected function fakePowerDns(): void
    {
        Http::fake([
            'pdns.test:8081/api/v1/servers/localhost/zones' => Http::response(['id' => 'x'], 201),
            'pdns.test:8081/api/v1/servers/localhost/zones/*' => function ($request) {
                return strtoupper($request->method()) === 'GET'
                    ? Http::response(['rrsets' => [
                        ['name' => 'example.com.', 'type' => 'SOA', 'ttl' => 3600, 'records' => [['content' => 'ns1.example.net. hostmaster.example.net. 1 10800 3600 604800 3600']]],
                        ['name' => 'example.com.', 'type' => 'NS', 'ttl' => 3600, 'records' => [['content' => 'ns1.example.net.']]],
                        ['name' => 'old.example.com.', 'type' => 'A', 'ttl' => 300, 'records' => [['content' => '198.51.100.99']]],
                    ]])
                    : Http::response('', 204);
            },
        ]);
    }
}
