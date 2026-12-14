# Nameservers and PowerDNS

The CDN's DNS is [PowerDNS Authoritative](https://doc.powerdns.com/authoritative/) with
[LUA records](https://doc.powerdns.com/authoritative/lua-records/). The panel manages its
zones through the HTTP API.

## Why PowerDNS LUA records

Global load balancing needs three things from DNS: answer per visitor location, leave out
servers that are down, and be changeable from software. PowerDNS does all three in the
authoritative server itself:

- a LUA record is evaluated per query, so the answer can depend on where the question
  comes from (`pickclosest`, with the client subnet resolvers pass on);
- `ifurlup` health-checks every address from the nameserver and only answers with the
  ones that respond, with no extra monitoring system in between;
- everything is ordinary zone data behind an HTTP API, so there is no separate GSLB
  appliance or anycast network to run.

The alternatives considered: anycast (needs your own address space and BGP at every
provider), a commercial GSLB or managed DNS with health checks (not self-hosted), and the
PowerDNS GeoIP backend (static maps, no health checks).

## Giving the nameservers an address

The names in `nameservers` (`ns1.example.net`, `ns2.example.net`) must resolve to your
PowerDNS:

1. Find the address of the DNS service
   (`kubectl -n cdn get svc cdn-control-pdns-dns`, or the host that runs Compose).
2. In the zone of `example.net`, create `A`/`AAAA` records for `ns1` and `ns2` with that
   address. If the nameservers live under the same domain you are moving, register them as
   *glue records* (host objects) at the registrar instead.
3. For each website, set these nameservers at the registrar of its domain.

!!! warning "One PowerDNS is one point of failure"
    The chart runs a single PowerDNS. DNS is what keeps everything else reachable, so
    for production run a second one elsewhere: PowerDNS as secondary with
    `enable-lua-records=yes` (LUA records transfer like other records), or two servers on
    a replicated database with `powerdns.enabled: false`.

## Geo steering needs a GeoIP database

`pickclosest` locates the visitor and the edge nodes with a GeoIP database in MaxMind
format (`.mmdb`), for example GeoLite2-City or DB-IP City Lite. Without one, the panel
offers round robin, weighted and failover steering, and the *Geo* option stays disabled.

With the chart: put the file on a volume and enable it.

```yaml
powerdns:
  geoip:
    enabled: true
    existingClaim: geoip-data      # a PVC that holds the file
    file: GeoLite2-City.mmdb
```

This adds to the PowerDNS configuration, and sets `CDN_GEOIP=true` on the panel:

```ini
launch=lmdb,geoip
geoip-database-files=mmdb:/geoip/GeoLite2-City.mmdb
```

!!! note "Not covered by the automated test"
    The end-to-end test exercises round robin, weighted and failover steering with real
    health checks. Geo steering needs a licensed database file and is not part of it:
    check it with `dig +subnet=<an address>/24 www.example.com @<nameserver>` from two
    regions after you enable it.

## Your own PowerDNS

Set `CDN_PDNS_URL` and `CDN_PDNS_API_KEY` (chart: `powerdns.enabled: false`,
`powerdns.externalUrl`). It needs, in `pdns.conf`:

```ini
api=yes
api-key=<the key>
webserver=yes
webserver-allow-from=<the panel only>
enable-lua-records=yes
edns-subnet-processing=yes
```

The health checks run **from the PowerDNS servers**: they must be able to reach port 80
of every edge node.
