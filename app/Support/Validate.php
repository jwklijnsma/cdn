<?php

namespace App\Support;

/**
 * Strict syntax checks for everything that ends up in a DNS zone, a Lua record or an nginx
 * configuration. Nothing here touches the framework, so the same checks guard the form
 * requests and the renderers.
 */
final class Validate
{
    public const RECORD_TYPES = ['A', 'AAAA', 'CNAME', 'TXT', 'MX', 'NS', 'SRV', 'CAA'];

    public const PROXIABLE = ['A', 'AAAA', 'CNAME'];

    /** A registrable zone name such as example.com (lower case, no trailing dot). */
    public static function domain(string $value): bool
    {
        return strlen($value) <= 253
            && preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/D', $value) === 1;
    }

    /** A host name as a record target; underscores are allowed in labels (e.g. _dmarc). */
    public static function hostname(string $value): bool
    {
        $value = rtrim($value, '.');

        return strlen($value) <= 253
            && preg_match('/^([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9_])?\.)*[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9_])?$/D', $value) === 1
            && ! self::ipv4($value);
    }

    /** A record name relative to the zone: "@", "www", "a.b", "*" or "*.dev". */
    public static function recordName(string $value): bool
    {
        if ($value === '@' || $value === '*') {
            return true;
        }
        $rest = str_starts_with($value, '*.') ? substr($value, 2) : $value;

        return strlen($value) <= 200 && self::hostname($rest) && ! str_ends_with($value, '.');
    }

    public static function ipv4(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    public static function ipv6(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    /** Null when the content fits the record type, otherwise a short reason. */
    public static function recordContent(string $type, string $content): ?string
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $content) === 1) {
            return 'Control characters are not allowed.';
        }

        return match ($type) {
            'A' => self::ipv4($content) ? null : 'Enter an IPv4 address.',
            'AAAA' => self::ipv6($content) ? null : 'Enter an IPv6 address.',
            'CNAME', 'NS', 'MX' => self::hostname(strtolower($content)) ? null : 'Enter a host name.',
            'TXT' => strlen($content) <= 2048 ? null : 'A TXT record holds at most 2048 characters.',
            'SRV' => preg_match('/^\d{1,5} \d{1,5} ([a-z0-9_-]+\.)*[a-z0-9_-]+\.?$/Di', $content) === 1 ? null : 'Use "weight port target".',
            'CAA' => preg_match('/^\d{1,3} (issue|issuewild|iodef) "[\x20\x21\x23-\x7e]{0,255}"$/D', $content) === 1 ? null : 'Use: 0 issue "ca.example.net".',
            default => 'Unsupported record type.',
        };
    }

    /** Absolute name with trailing dot for a record name inside a zone. */
    public static function fqdn(string $name, string $domain): string
    {
        return ($name === '@' ? $domain : $name.'.'.$domain).'.';
    }
}
