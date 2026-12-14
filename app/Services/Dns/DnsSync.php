<?php

namespace App\Services\Dns;

use App\Models\EdgeNode;
use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Makes PowerDNS serve what the panel holds. A sync reads the zone, compares it with the
 * wanted record sets and sends only the difference, so it is safe to run again at any time
 * (the scheduler does, to repair drift).
 */
class DnsSync
{
    public function __construct(private readonly PowerDnsClient $pdns) {}

    /** @return bool false when PowerDNS could not be updated; the reason is stored on the site */
    public function site(Site $site): bool
    {
        try {
            $changes = $this->reconcile($site);
            $site->forceFill(['dns_synced_at' => now(), 'dns_error' => null])->save();
            if ($changes > 0) {
                Log::info("dns: {$site->domain}: {$changes} record set(s) updated");
            }

            return true;
        } catch (PowerDnsException|\InvalidArgumentException $e) {
            $site->forceFill(['dns_error' => $e->getMessage()])->save();
            Log::warning("dns: {$site->domain}: {$e->getMessage()}");

            return false;
        }
    }

    /** @return int number of sites that failed */
    public function all(): int
    {
        return Site::query()->get()->reject(fn (Site $site) => $this->site($site))->count();
    }

    public function remove(Site $site): void
    {
        $this->pdns->deleteZone($site->domain);
    }

    /** @return array<string, array{name: string, type: string, ttl: int, records: list<string>}> */
    public function desired(Site $site): array
    {
        $nodes = EdgeNode::query()->takingTraffic()->orderBy('id')->get(['ipv4', 'ipv6', 'weight', 'priority'])->toArray();
        $records = $site->records()->orderBy('id')->get()->map->only(['name', 'type', 'content', 'ttl', 'priority', 'proxied'])->all();

        return ZoneBuilder::build($site->only(['domain', 'steering', 'proxied_ttl', 'status']), $records, $nodes);
    }

    private function reconcile(Site $site): int
    {
        $desired = $this->desired($site);
        $zone = $this->pdns->zone($site->domain);
        if ($zone === null) {
            $this->pdns->createZone($site->domain, config('cdn.powerdns.nameservers'));
            $zone = $this->pdns->zone($site->domain) ?? ['rrsets' => []];
        }

        $apex = $site->domain.'.';
        $current = [];
        foreach ($zone['rrsets'] ?? [] as $set) {
            // The SOA and the zone's own NS records belong to PowerDNS (created with the zone).
            if ($set['type'] === 'SOA' || ($set['type'] === 'NS' && $set['name'] === $apex)) {
                continue;
            }
            $current[$set['name'].'|'.$set['type']] = self::comparable((int) $set['ttl'], array_column($set['records'] ?? [], 'content'));
        }

        // Deletes go first: a name that changes from CNAME to A needs the CNAME gone before the A arrives.
        $changes = [];
        foreach (array_diff_key($current, $desired) as $key => $set) {
            [$name, $type] = explode('|', $key);
            $changes[] = ['name' => $name, 'type' => $type, 'changetype' => 'DELETE'];
        }
        foreach ($desired as $key => $set) {
            if ($set['type'] === 'NS' && $set['name'] === $apex) {
                continue;
            }
            if (($current[$key] ?? null) !== self::comparable($set['ttl'], $set['records'])) {
                $changes[] = [
                    'name' => $set['name'], 'type' => $set['type'], 'ttl' => $set['ttl'], 'changetype' => 'REPLACE',
                    'records' => array_map(fn ($content) => ['content' => $content, 'disabled' => false], $set['records']),
                ];
            }
        }
        if ($changes !== []) {
            $this->pdns->patch($site->domain, $changes);
        }

        return count($changes);
    }

    /**
     * PowerDNS may split long TXT / LUA strings at other places than we do; compare the joined text.
     *
     * @param  list<string>  $contents
     * @return array{ttl: int, records: list<string>}
     */
    private static function comparable(int $ttl, array $contents): array
    {
        $contents = array_map(fn ($c) => str_replace('" "', '', $c), $contents);
        sort($contents);

        return ['ttl' => $ttl, 'records' => $contents];
    }
}
