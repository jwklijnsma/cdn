<?php

namespace App\Services\Dns;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The parts of the PowerDNS Authoritative HTTP API the panel needs.
 * https://doc.powerdns.com/authoritative/http-api/
 */
class PowerDnsClient
{
    public function configured(): bool
    {
        return config('cdn.powerdns.url') !== '' && (string) config('cdn.powerdns.key') !== '';
    }

    /** @return array<string, mixed>|null the zone with its rrsets, or null when it does not exist */
    public function zone(string $domain): ?array
    {
        $response = $this->send('get', '/zones/'.$domain.'.');
        if ($response->status() === 404 || $response->status() === 422) {
            return null;
        }

        return $this->check($response)->json();
    }

    /** @param list<string> $nameservers */
    public function createZone(string $domain, array $nameservers): void
    {
        $this->check($this->send('post', '/zones', [
            'name' => $domain.'.',
            'kind' => 'Native',
            'nameservers' => array_map(fn ($ns) => rtrim($ns, '.').'.', $nameservers),
            'soa_edit_api' => 'DEFAULT',
        ]));
    }

    /** @param list<array<string, mixed>> $rrsets */
    public function patch(string $domain, array $rrsets): void
    {
        $this->check($this->send('patch', '/zones/'.$domain.'.', ['rrsets' => $rrsets]));
    }

    public function deleteZone(string $domain): void
    {
        $response = $this->send('delete', '/zones/'.$domain.'.');
        if ($response->status() !== 404 && $response->status() !== 422) {
            $this->check($response);
        }
    }

    /** @return array<string, mixed> */
    public function server(): array
    {
        return $this->check($this->send('get', ''))->json();
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(config('cdn.powerdns.url').'/api/v1/servers/'.rawurlencode((string) config('cdn.powerdns.server')))
            ->withHeaders(['X-API-Key' => (string) config('cdn.powerdns.key')])
            ->acceptJson()->asJson()
            ->timeout((int) config('cdn.powerdns.timeout'));
    }

    /** @param array<string, mixed> $data */
    private function send(string $method, string $path, array $data = []): Response
    {
        if (! $this->configured()) {
            throw new PowerDnsException('PowerDNS is not configured (CDN_PDNS_URL / CDN_PDNS_API_KEY).');
        }
        try {
            // Upper case: HTTP methods are case-sensitive and not every HTTP client normalises them.
            return $this->request()->send(strtoupper($method), $path, $data === [] ? [] : ['json' => $data]);
        } catch (ConnectionException $e) {
            throw new PowerDnsException('PowerDNS is not reachable: '.$e->getMessage(), previous: $e);
        }
    }

    private function check(Response $response): Response
    {
        if ($response->failed()) {
            $error = $response->json('error') ?? substr($response->body(), 0, 200);
            throw new PowerDnsException("PowerDNS answered {$response->status()}: {$error}");
        }

        return $response;
    }
}
