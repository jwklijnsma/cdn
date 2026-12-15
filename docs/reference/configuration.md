# Configuration

The control server is configured with environment variables. The Helm chart sets them
from its values; with Compose they are in `deploy/.env`.

## Control server

| Variable | Meaning | Default |
|---|---|---|
| `APP_URL` | public URL of the panel | `http://localhost:8080` |
| `APP_KEY` | encryption key; generated in `/data/app.key` when unset | generated |
| `DB_CONNECTION` | `sqlite` or `pgsql` | `sqlite` |
| `DB_DATABASE` | SQLite file, or the PostgreSQL database | `/data/database.sqlite` |
| `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` | PostgreSQL | |
| `SESSION_SECURE_COOKIE` | `true` behind HTTPS | `false` |
| `CDN_NAME` | name shown in the panel and in authenticator apps | `CDN Control` |
| `CDN_ADMIN_EMAIL`, `CDN_ADMIN_PASSWORD`, `CDN_ADMIN_NAME` | first administrator, created when there are no users | |
| `CDN_REQUIRE_2FA` | everyone must set up two-factor authentication | `false` |
| `CDN_PASSWORD_MIN` | minimum password length | `12` |
| `CDN_TRUSTED_PROXIES` | proxies whose `X-Forwarded-*` headers are believed | private ranges |
| `CDN_PDNS_URL` | PowerDNS API, e.g. `http://powerdns:8081` | |
| `CDN_PDNS_API_KEY` | its API key | |
| `CDN_PDNS_SERVER` | server id in the API | `localhost` |
| `CDN_NAMESERVERS` | comma-separated names of your nameservers | `ns1.example.net,ns2.example.net` |
| `CDN_GEOIP` | PowerDNS has a GeoIP database: enables geo steering | `false` |
| `CDN_CONTROL_URL` | URL the agents use, shown in install commands | `APP_URL` |
| `CDN_EDGE_INTERVAL` | seconds between agent syncs | `15` |
| `CDN_EDGE_OFFLINE_AFTER` | seconds without sync before a node shows offline | `90` |
| `CDN_EDGE_IMAGE` | edge image shown in install commands | `ghcr.io/jwklijnsma/cdn-edge:latest` |

## Commands

Run in the control container.

| Command | Does |
|---|---|
| `php artisan cdn:user <email> [--role=] [--name=]` | create a user, or reset password and role |
| `php artisan cdn:dns-sync` | write every zone to PowerDNS |
| `php artisan cdn:prune` | drop audit entries older than a year |

## Edge agent

See [Edge node on a VM](../install/edge-vm.md#with-a-container-recommended).

## Helm values

`helm show values oci://ghcr.io/jwklijnsma/charts/cdn-control` and
`helm show values oci://ghcr.io/jwklijnsma/charts/cdn-edge` list every value with a comment.
