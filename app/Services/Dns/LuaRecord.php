<?php

namespace App\Services\Dns;

use App\Support\Validate;
use InvalidArgumentException;

/**
 * Builds the PowerDNS LUA records that do the global load balancing: PowerDNS health-checks
 * every edge node itself (ifurlup) and answers with the nodes the steering policy picks.
 *
 * https://doc.powerdns.com/authoritative/lua-records/
 */
final class LuaRecord
{
    public const STEERING = ['geo', 'weighted', 'failover', 'all'];

    public const HEALTH_PATH = '/.cdn/health';

    public const HEALTH_BODY = 'cdn-ok';

    /**
     * @param  'A'|'AAAA'  $family
     * @param  list<array{ip: string, weight?: int, priority?: int}>  $nodes
     */
    public static function code(string $family, string $steering, string $host, array $nodes): string
    {
        if (! in_array($steering, self::STEERING, true)) {
            throw new InvalidArgumentException("Unknown steering policy: {$steering}");
        }
        if (! Validate::hostname($host)) {
            throw new InvalidArgumentException("Not a host name: {$host}");
        }
        if ($nodes === []) {
            throw new InvalidArgumentException('A load-balanced record needs at least one node.');
        }
        foreach ($nodes as $node) {
            $ok = $family === 'AAAA' ? Validate::ipv6($node['ip']) : Validate::ipv4($node['ip']);
            if (! $ok) {
                throw new InvalidArgumentException("Not an {$family} address: {$node['ip']}");
            }
        }

        $url = "'http://".rtrim($host, '.').self::HEALTH_PATH."'";
        $match = "stringmatch='".self::HEALTH_BODY."'";
        $quote = fn (array $list) => '{'.implode(',', array_map(fn ($n) => "'".$n['ip']."'", $list)).'}';

        if ($steering === 'failover') {
            $groups = [];
            foreach ($nodes as $node) {
                $groups[(int) ($node['priority'] ?? 1)][] = $node;
            }
            ksort($groups);

            return "ifurlup({$url}, {".implode(',', array_map($quote, $groups))."}, {selector='all', {$match}})";
        }

        if ($steering === 'weighted') {
            $weights = implode(',', array_map(fn ($n) => "['".$n['ip']."']=".max(1, (int) ($n['weight'] ?? 1)), $nodes));

            // A leading ";" tells PowerDNS this is a full Lua chunk with its own "return".
            return ";local up=ifurlup({$url}, {{$quote($nodes)}}, {selector='all', {$match}}) "
                ."local w={{$weights}} local t={} "
                .'for _,ip in ipairs(up) do t[#t+1]={w[ip] or 1, ip} end '
                .'return pickwrandom(t)';
        }

        $selector = $steering === 'geo' ? 'pickclosest' : 'all';

        return "ifurlup({$url}, {{$quote($nodes)}}, {selector='{$selector}', {$match}})";
    }

    /** Record content in zone-file form: the answer type, then the code as <= 255 byte strings. */
    public static function content(string $family, string $code): string
    {
        return $family.' '.self::quote($code);
    }

    /** Text as one or more quoted character-strings (each at most 255 bytes on the wire). */
    public static function quote(string $text): string
    {
        $chunks = $text === '' ? [''] : str_split($text, 200);

        return implode(' ', array_map(fn ($c) => '"'.addcslashes($c, '"\\').'"', $chunks));
    }
}
