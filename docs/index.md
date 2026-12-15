# CDN

A content delivery network you run yourself, on servers and clusters from any provider.

- **Control panel** (Laravel): websites, DNS records, load balancing, caching, certificates,
  edge nodes, users. Sign-in with two-factor authentication, roles and an audit log.
- **Global load balancing** with PowerDNS: every proxied host name is a LUA record. PowerDNS
  health-checks the edge nodes itself and answers with the closest healthy one.
- **Edge nodes** on VMs or Kubernetes: nginx with a cache, configured by a small agent that
  fetches everything from the control server. Nothing connects *to* an edge node.
- **Helm charts** for the control server (with PowerDNS) and for the edge.

![The DNS page of a website](assets/dns.png)

## How the parts fit

```mermaid
flowchart LR
  visitor([Visitor]) -- "1. where is www.example.com?" --> pdns[PowerDNS<br>LUA records]
  pdns -- "2. closest healthy node" --> visitor
  visitor -- "3. HTTPS" --> edge1[Edge node<br>VM, provider A]
  edge1 -- "cache miss" --> origin[(Your origin)]
  panel[Control panel<br>Laravel] -- "zones, LUA records (API)" --> pdns
  edge1 -. "agent: sync every 15 s" .-> panel
  edge2[Edge node<br>Kubernetes, provider B] -. "agent" .-> panel
  pdns -. "health checks" .-> edge1
  pdns -. "health checks" .-> edge2
```

1. You add a website and its DNS records in the panel and mark the web host names as
   **Proxied**. The panel writes the zone to PowerDNS.
2. For a proxied name, PowerDNS answers with the address of an edge node instead of your
   origin: the closest one that passes its health check.
3. The edge node serves the request from its cache or fetches it from your origin.

## Where to start

| You want to | Read |
|---|---|
| See it work on one machine | [Try it with Docker Compose](getting-started/quickstart.md) |
| Run the control server on Kubernetes | [Control server on Kubernetes](install/kubernetes.md) |
| Add edge capacity | [Edge on Kubernetes](install/edge-kubernetes.md), [Edge on a VM](install/edge-vm.md) |
| Know what is protected and how | [Security](security.md) |
| Know what it does not do yet | [Limits and roadmap](reference/limits.md) |
