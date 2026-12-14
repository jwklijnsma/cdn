# Edge node on a VM

Any VM with a public address works, at any provider. In the panel: **Providers > Add a
provider** (kind *Virtual machines*), then **Edge nodes > Add a node** with the address of
the VM. The panel shows the token and the command.

## With a container (recommended)

```bash
docker run -d --name cdn-edge --restart unless-stopped \
  -p 80:80 -p 443:443 -v cdn-cache:/var/cache/nginx \
  -e CDN_CONTROL_URL=https://cdn-control.example.net \
  -e CDN_TOKEN=cdn_... \
  ghcr.io/jwklijnsma/cdn-edge:latest
```

The image is nginx running as a normal user plus the agent. Settings:

| Variable | Meaning | Default |
|---|---|---|
| `CDN_CONTROL_URL` | URL of the control server (https) | required |
| `CDN_TOKEN` or `CDN_TOKEN_FILE` | the node token | required |
| `CDN_CACHE_SIZE` | size of the cache on disk | `10g` |
| `CDN_CA_FILE` | CA bundle, when the control server uses a private CA | system CAs |

## Without containers (systemd)

For Debian/Ubuntu and RHEL-family systems, `edge/install.sh` installs the distribution's
nginx and the agent as a service:

```bash
git clone https://github.com/jwklijnsma/cdn.git && cd cdn
sudo CDN_CONTROL_URL=https://cdn-control.example.net CDN_TOKEN=cdn_... sh edge/install.sh
journalctl -u cdn-agent -f
```

!!! note
    The container image is what the end-to-end test runs on every change. The systemd
    route shares the agent but depends on the nginx your distribution ships; check it on
    a test VM first.

## Firewall

| Direction | Port | Why |
|---|---|---|
| in | 80, 443 from anywhere | visitors, and the health checks of PowerDNS (port 80) |
| out | 443 to the control server | the agent |
| out | to your origins | fetching content |

Nothing needs to connect to the node for management: the agent only makes outgoing calls.

## Taking a node out

Set its state to **Draining** in the panel: DNS stops handing it out while it keeps
serving visitors who still have the old answer. After the TTL of the proxied names (60
seconds by default) plus some margin, stop it. **Disabled** also locks the agent out.
