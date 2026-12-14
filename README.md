# CDN

A content delivery network you run yourself, on servers and clusters from any provider.

- **Control panel** (Laravel): websites, DNS, load balancing, caching, certificates, edge
  nodes and users. Sign-in with two-factor authentication, roles and an audit log.
- **Global load balancing** with PowerDNS LUA records: PowerDNS health-checks the edge
  nodes and answers with the closest healthy one (or weighted, failover, round robin).
- **Edge nodes** on VMs or Kubernetes: caching nginx, configured by an agent that pulls
  from the control server.
- **Helm charts**: `cdn-control` (panel + PowerDNS) and `cdn-edge`.

![The DNS page of a website](docs/assets/dns.png)

**Documentation: <https://jwklijnsma.github.io/cdn/>**

## Try it

```bash
git clone https://github.com/jwklijnsma/cdn.git && cd cdn
cp deploy/.env.example deploy/.env    # set CDN_ADMIN_PASSWORD and CDN_PDNS_API_KEY
docker compose -f deploy/docker-compose.yml up -d --build
```

Open <http://localhost:8080>. The [quick start](https://jwklijnsma.github.io/cdn/getting-started/quickstart/)
continues from there.

## Install

```bash
# control server (panel + PowerDNS)
helm upgrade --install cdn-control oci://ghcr.io/jwklijnsma/charts/cdn-control \
  --namespace cdn --create-namespace \
  --set panelUrl=https://cdn-control.example.net --set admin.email=you@example.net

# an edge node in any cluster, with the token the panel shows
helm upgrade --install cdn-edge oci://ghcr.io/jwklijnsma/charts/cdn-edge \
  --namespace cdn-edge --create-namespace \
  --set controlUrl=https://cdn-control.example.net --set token=cdn_...

# an edge node on any VM
docker run -d --name cdn-edge --restart unless-stopped -p 80:80 -p 443:443 \
  -v cdn-cache:/var/cache/nginx \
  -e CDN_CONTROL_URL=https://cdn-control.example.net -e CDN_TOKEN=cdn_... \
  ghcr.io/jwklijnsma/cdn-edge:latest
```

## Status

Early. Read [Limits and roadmap](https://jwklijnsma.github.io/cdn/reference/limits/) before
you put a domain on it: certificates are uploaded by hand, there is no DNSSEC yet, and the
chart runs a single PowerDNS.

## Development

```bash
composer install
vendor/bin/pint --test && vendor/bin/phpunit
CDN_E2E_BUILD=1 tests/e2e/run.sh      # real PowerDNS, edge node and origin in Docker
```

MIT licensed.
