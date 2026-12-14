# SSL/TLS and origin

## Visitors to edge

Upload a certificate per website: the certificate with its chain and the private key, both
in PEM. The panel checks that the key belongs to the certificate, keeps only the names
under the website's domain, and stores the key encrypted. A wildcard certificate
(`*.example.com`) covers every one-label host name under the domain.

- A proxied host name with a matching, unexpired certificate is served on 443.
- A host name without one is served over **HTTP only**. The page lists both.
- When several certificates match, the one that expires last is used. Upload the renewed
  certificate before the old one expires, then delete the old one.
- **Always use HTTPS** redirects HTTP to HTTPS for host names that have a certificate.

Certificates are not requested or renewed automatically yet; see
[Limits and roadmap](../reference/limits.md).

## Edge to origin

| Setting | Meaning |
|---|---|
| Protocol and port | how the edge connects to the origin (`https`/443 unless you change it) |
| Host header | the host name sent to the origin; by default the one the visitor asked for |
| Verify the origin certificate | off: any certificate is accepted (encrypted, not authenticated). On: the origin must present a certificate from a public authority for the host name |

Use HTTPS with verification whenever the origin has a real certificate: otherwise someone
between the edge and the origin can read and change the traffic.
