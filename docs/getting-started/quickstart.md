# Try it with Docker Compose

The whole CDN on one machine: the panel, PowerDNS, one edge node and a demo origin. Good
for a look around and for development. For real use, see [Install](../install/kubernetes.md).

You need Docker with the Compose plugin.

## 1. Start the panel and PowerDNS

```bash
git clone https://github.com/jwklijnsma/cdn.git && cd cdn
cp deploy/.env.example deploy/.env
```

Edit `deploy/.env`: set `CDN_ADMIN_PASSWORD` (12 characters or more) and `CDN_PDNS_API_KEY`
(`openssl rand -hex 24`). Then:

```bash
docker compose -f deploy/docker-compose.yml up -d --build
```

Open <http://localhost:8080> and sign in with `CDN_ADMIN_EMAIL` and the password.

## 2. Add an edge node

1. **Providers > Add a provider**: any name, kind *Virtual machines*.
2. **Edge nodes > Add a node**: a name, and no address yet.
3. The panel shows the **node token** once. Put it in `deploy/.env` as `CDN_EDGE_TOKEN`
   and start the edge and the demo origin:

    ```bash
    docker compose -f deploy/docker-compose.yml --profile edge up -d
    ```

4. Within a few seconds the node is **Online** in the panel. Now give it its address:
   **Edit** the node and enter the address of the edge container as IPv4.

    ```bash
    docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' cdn-edge-1
    ```

On a real edge node this is the public address of the VM or load balancer; here PowerDNS
only needs to reach the container for its health checks.

## 3. Add a website

Follow [First website](first-website.md) with these values:

- domain `demo.example`
- **SSL/TLS and origin**: protocol *HTTP*, port `8080` (the demo origin)
- a record `www`, type `CNAME`, content `origin`, **Proxied**

Then ask the pieces directly:

```bash
# PowerDNS answers with the edge node, not with the origin
dig +short @127.0.0.1 -p 5300 www.demo.example

# the edge node serves the site; the second request comes from the cache
curl -s -o /dev/null -D - -H 'Host: www.demo.example' http://localhost:8081/ | grep -i x-cache
```

## Clean up

```bash
docker compose -f deploy/docker-compose.yml --profile edge down --volumes
```
