# Global load balancing

The **Load balancing** page of a website decides which edge node a visitor gets. The
decision is made by PowerDNS at query time, for every proxied name.

![Load balancing page](../assets/load-balancing.png)

## Steering policies

| Policy | PowerDNS answers with | Use it when |
|---|---|---|
| **Geo** | the healthy node closest to the visitor | you have nodes in several regions ([needs a GeoIP database](../install/powerdns.md#geo-steering-needs-a-geoip-database)) |
| **Weighted** | one healthy node, chosen by weight | nodes differ in size, or you shift traffic gradually |
| **Failover** | the healthy nodes with the lowest priority number; the next group when all of those are down | one location is primary, another stands by |
| **Round robin** | all healthy nodes | similar nodes close together |

Weight and priority are set per edge node (**Edge nodes > Edit**).

## Health checks

PowerDNS requests `http://<name>/.cdn/health` on every node every few seconds and expects
the text `cdn-ok`. A node that does not answer is left out of the answers until it does
again. When *no* node answers, PowerDNS hands out all of them: a wrong health check must
not take a website offline.

How fast visitors move away from a failed node depends on the **TTL of proxied names**
(60 seconds by default): resolvers keep an answer that long.

## What is published

The bottom of the page shows the exact LUA records. For geo steering with two nodes:

```text
www.example.com  60  IN  LUA  A  "ifurlup('http://www.example.com/.cdn/health', {{'203.0.113.10','203.0.113.20'}}, {selector='pickclosest', stringmatch='cdn-ok'})"
```

## Node states

| State | DNS | Agent |
|---|---|---|
| Active | handed out when healthy | syncs |
| Draining | not handed out | syncs, keeps serving existing visitors |
| Disabled | not handed out | refused |

A node is shown **Offline** in the panel when its agent has not synced for 90 seconds.
That is information for you; whether DNS hands a node out is decided by the health checks
of PowerDNS alone.
