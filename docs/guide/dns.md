# DNS and proxied names

The **DNS** page of a website holds its zone. Every change is written to PowerDNS at once;
*Sync to PowerDNS* repeats that by hand, and a scheduler does it every five minutes.

## Record types

`A`, `AAAA`, `CNAME`, `TXT`, `MX`, `NS`, `SRV` and `CAA`.

| Field | Notes |
|---|---|
| Name | `@` for the domain itself, a label such as `www`, or `*` for a wildcard. The full name works too. |
| Content | For `TXT` enter the text without quotes; long values are split for you. `SRV`: `weight port target`. `CAA`: `0 issue "ca.example.net"`. |
| Priority | `MX` and `SRV` only. |
| TTL | 30 seconds to 7 days. Proxied names use the TTL from the *Load balancing* page. |

The zone's own `NS` and `SOA` records are created with the zone from the nameservers you
configured; you cannot add an `NS` record for `@`.

## Proxied or DNS only

`A`, `AAAA` and `CNAME` records have a proxy switch.

**Proxied**
:   Visitors get the address of an edge node. The content of the record is the **origin**
    the edge nodes fetch from, and is not published. Several `A`/`AAAA` records with the
    same name are several origin servers; the edge spreads requests over them and skips one
    that fails.

**DNS only**
:   The record is published as you entered it. Use it for everything that is not HTTP(S):
    mail, SSH, game servers.

The switch belongs to the host name: all address records of one name are proxied or none.

A proxied `CNAME` works at the zone apex (`@`) too, because visitors receive address
records. A wildcard or a name with an underscore cannot be proxied.

!!! tip "Keep the origin hidden"
    A proxied name hides the origin, but a DNS-only record that points at the same server
    (`direct`, `mail`, `ftp`) gives it away. Use a different address for those, and let
    the origin's firewall accept HTTP(S) from your edge nodes only.

## When there is no edge node

A proxied name is answered with its origin when the website is **paused** or when no edge
node is active. The website stays reachable while you build up the edge.
