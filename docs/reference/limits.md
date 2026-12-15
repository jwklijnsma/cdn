# Limits and roadmap

What this version does not do. Plan around these.

## Not there yet

- **Automatic certificates.** Certificates are uploaded by hand. Planned: ACME with the
  DNS-01 challenge through PowerDNS, which also covers wildcards.
- **DNSSEC.** Zones are not signed.
- **A second nameserver.** The chart runs one PowerDNS; see
  [Nameservers and PowerDNS](../install/powerdns.md) for how to add one yourself.
- **Per-website node selection.** Every active edge node serves every website.
- **Page rules, WAF, rate limiting, DDoS protection.** The edge is a caching reverse
  proxy. It does not filter traffic.
- **Analytics.** Requests are in the edge's access log (stdout), not in the panel.
- **HTTP/3**, and a default HTTPS answer for unknown host names (a client that asks for a
  name the node does not serve over HTTPS gets the certificate of another website).
- **Single sign-on** (OIDC) and API tokens for automation.
- **Provisioning.** The panel does not create VMs or clusters at a provider; you start
  the edge yourself and the panel configures it.

## By design

- The panel and PowerDNS are a control plane: when they are down, the edge nodes keep
  serving with their last configuration, but DNS needs at least one PowerDNS to answer.
- Health checks come from the nameservers, so they see the edge from there, not from
  where visitors are.
- DNS steering works per resolver, and resolvers cache for the TTL. Failover takes the
  TTL of proxied names (60 seconds by default), not milliseconds.
- Host name origins (`CNAME`) are resolved by the edge node at request time; address
  origins get nginx's health tracking and connection reuse.
