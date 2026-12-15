# First website

You have a control server, PowerDNS and at least one edge node that is **Online**.

## 1. Add the website

**Websites > Add a website**, enter the domain (`example.com`). The panel creates the zone
in PowerDNS. Nothing changes for visitors yet: the domain still uses its old nameservers.

## 2. Add the records

On the **DNS** page, enter every record the domain has today: mail (MX), verification
records (TXT), subdomains. For the host names the CDN should serve, the content is your
**origin** and the record is **Proxied**:

| Type | Name | Content | Proxy status |
|---|---|---|---|
| A | `@` | address of your origin server | Proxied |
| A | `www` | address of your origin server | Proxied |
| MX | `@` | `mail.example.com`, priority 10 | DNS only |
| TXT | `@` | `v=spf1 mx -all` | DNS only |

Proxied means: DNS answers with an edge node, and the edge nodes fetch from the content
you entered. The origin address is not published. More in [DNS and proxied names](../guide/dns.md).

## 3. Tell the edge how to reach the origin

**SSL/TLS and origin**: HTTPS or HTTP, the port, and whether the origin's certificate must
be valid. Upload a certificate for the host names so the edge answers over HTTPS
([SSL/TLS and origin](../guide/tls.md)).

## 4. Check before you switch

Ask your own nameserver and an edge node directly, before any visitor does:

```bash
dig +short @<address of your PowerDNS> www.example.com
curl -sI --resolve www.example.com:443:<address of an edge node> https://www.example.com/
```

## 5. Switch the nameservers

At the registrar of the domain, set the nameservers the panel shows (the ones in
`nameservers` / `CDN_NAMESERVERS`). From then on your PowerDNS answers for the domain.
[Nameservers and PowerDNS](../install/powerdns.md) explains how to give those names an
address.

To step back at any time: **Overview > Pause**. DNS then answers with your origin again.
