# Control server on Kubernetes

The `cdn-control` chart installs the panel and, unless you bring your own, PowerDNS.

## Requirements

- Kubernetes 1.26 or newer and Helm 3.
- A storage class for two small volumes (the panel's database and the PowerDNS zones).
- A way to publish the panel over **HTTPS** (an ingress controller, preferably with
  cert-manager). The edge agents use the same URL.
- A `LoadBalancer` address for DNS (UDP and TCP 53) that is reachable from the internet.

## Install

```yaml title="values.yaml"
panelUrl: https://cdn-control.example.net
admin:
  email: you@example.net
nameservers:
  - ns1.example.net
  - ns2.example.net
ingress:
  enabled: true
  className: nginx
  host: cdn-control.example.net
  annotations:
    cert-manager.io/cluster-issuer: letsencrypt
```

```bash
helm upgrade --install cdn-control oci://ghcr.io/jwklijnsma/charts/cdn-control \
  --namespace cdn --create-namespace -f values.yaml
```

The notes after the install show how to read the generated administrator password and the
address of the DNS service. At the first sign-in you set up two-factor authentication
(`security.require2fa`, on by default).

## What the chart creates

| Object | Purpose |
|---|---|
| Deployment `cdn-control` | the panel, plus a scheduler container that repairs DNS drift every five minutes |
| StatefulSet `cdn-control-pdns` | PowerDNS Authoritative with LUA records, zones on a volume (LMDB) |
| Service `cdn-control-pdns-dns` | DNS on port 53, type `LoadBalancer` |
| Service `cdn-control-pdns-api` | the PowerDNS API, inside the cluster only |
| NetworkPolicy | only the panel may reach the PowerDNS API |
| Secret | app key, PowerDNS API key, administrator password (generated once, kept on upgrades) |

All containers run as a normal user with a read-only root filesystem (PowerDNS: no added
privileges) and without a service account token.

## Choices

**Database.** The default is SQLite on a volume: one replica, nothing else to run. For
more than one replica use PostgreSQL:

```yaml
database:
  type: pgsql
  host: postgres.db.svc
  name: cdn
  username: cdn
  password: "..."       # or existingSecret with the key db-password
replicaCount: 2
```

**Your own secret.** Set `existingSecret` to a Secret with the keys `app-key`
(`base64:` plus 32 random bytes in base64), `pdns-api-key`, `admin-password` and, for
PostgreSQL, `db-password`.

**Your own PowerDNS.** `powerdns.enabled: false` and `powerdns.externalUrl`. It needs
`enable-lua-records=yes`; see [Nameservers and PowerDNS](powerdns.md).

!!! warning "Back up the app key"
    The app key encrypts the certificate private keys and two-factor secrets in the
    database. Without it they cannot be read. Keep a copy of the Secret outside the cluster.
