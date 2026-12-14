<?php

namespace App\Services\Dns;

use App\Support\Validate;

/**
 * Turns a site, its records and the edge nodes into the record sets PowerDNS should serve.
 * Proxied names become LUA records that answer with edge nodes; everything else is published
 * as entered. A paused site, or one without usable nodes, is served "DNS only".
 */
final class ZoneBuilder
{
    /**
     * @param  array{domain: string, steering: string, proxied_ttl: int, status: string}  $site
     * @param  list<array{name: string, type: string, content: string, ttl: int, priority: ?int, proxied: bool}>  $records
     * @param  list<array{ipv4: ?string, ipv6: ?string, weight: int, priority: int}>  $nodes  the nodes that take traffic
     * @return array<string, array{name: string, type: string, ttl: int, records: list<string>}>
     */
    public static function build(array $site, array $records, array $nodes): array
    {
        $domain = $site['domain'];
        $v4 = array_values(array_filter(array_map(fn ($n) => $n['ipv4'] ? ['ip' => $n['ipv4']] + $n : null, $nodes)));
        $v6 = array_values(array_filter(array_map(fn ($n) => $n['ipv6'] ? ['ip' => $n['ipv6']] + $n : null, $nodes)));
        $proxy = $site['status'] === 'active' && ($v4 !== [] || $v6 !== []);

        $sets = [];
        $proxiedNames = [];
        foreach ($records as $r) {
            $fqdn = Validate::fqdn($r['name'], $domain);
            if ($proxy && $r['proxied'] && in_array($r['type'], Validate::PROXIABLE, true)) {
                $proxiedNames[$fqdn] = true;

                continue;
            }
            if ($r['type'] === 'CNAME' && $r['name'] === '@') {
                continue; // a CNAME cannot live at the zone apex; it only works proxied
            }
            $key = $fqdn.'|'.$r['type'];
            $sets[$key] ??= ['name' => $fqdn, 'type' => $r['type'], 'ttl' => (int) $r['ttl'], 'records' => []];
            $sets[$key]['ttl'] = min($sets[$key]['ttl'], (int) $r['ttl']);
            $sets[$key]['records'][] = self::format($r);
        }

        foreach (array_keys($proxiedNames) as $fqdn) {
            // The edge nodes answer for this name; plain address records would bypass them.
            unset($sets[$fqdn.'|A'], $sets[$fqdn.'|AAAA'], $sets[$fqdn.'|CNAME']);
            $lua = [];
            if ($v4 !== []) {
                $lua[] = LuaRecord::content('A', LuaRecord::code('A', $site['steering'], $fqdn, $v4));
            }
            if ($v6 !== []) {
                $lua[] = LuaRecord::content('AAAA', LuaRecord::code('AAAA', $site['steering'], $fqdn, $v6));
            }
            $sets[$fqdn.'|LUA'] = ['name' => $fqdn, 'type' => 'LUA', 'ttl' => max(1, (int) $site['proxied_ttl']), 'records' => $lua];
        }

        foreach ($sets as &$set) {
            $set['records'] = array_values(array_unique($set['records']));
            sort($set['records']);
        }
        ksort($sets);

        return $sets;
    }

    /** @param array{type: string, content: string, priority: ?int} $r */
    private static function format(array $r): string
    {
        $dot = fn (string $host) => rtrim(strtolower($host), '.').'.';

        return match ($r['type']) {
            'CNAME', 'NS' => $dot($r['content']),
            'MX' => ((int) ($r['priority'] ?? 10)).' '.$dot($r['content']),
            'SRV' => ((int) ($r['priority'] ?? 0)).' '.preg_replace_callback('/\S+$/', fn ($m) => $dot($m[0]), $r['content']),
            'TXT' => LuaRecord::quote($r['content']),
            default => $r['content'],
        };
    }
}
