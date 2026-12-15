# Edge node on Kubernetes

One install of the `cdn-edge` chart is one edge node: a set of nginx pods behind a
`LoadBalancer` service. Run it in every cluster, at every provider, where you want capacity.

## 1. Add the node in the panel

**Providers > Add a provider** with kind *Kubernetes cluster*, then **Edge nodes > Add a
node**. Leave the addresses empty for now: the load balancer does not exist yet, and a
node without an address gets no visitors. The panel shows the token and the command.

## 2. Install the chart

```bash
helm upgrade --install cdn-edge oci://ghcr.io/jwklijnsma/charts/cdn-edge \
  --namespace cdn-edge --create-namespace \
  --set controlUrl=https://cdn-control.example.net \
  --set token=cdn_...
```

Prefer a Secret you manage yourself? Create one with the key `token` and set
`existingSecret`.

## 3. Give the node its address

```bash
kubectl -n cdn-edge logs deploy/cdn-edge -f # "configuration ... applied"
kubectl -n cdn-edge get svc cdn-edge        # EXTERNAL-IP
```

When the node shows **Online** in the panel, edit it and enter the `EXTERNAL-IP` as its
address. From that moment DNS hands it out.

## Good to know

- **Replicas** (`replicaCount`, default 2) each keep their own cache and sync on their own.
  A purge reaches every replica.
- **The cache** lives in an `emptyDir` (`cache.volumeSize`) and is lost when a pod is
  replaced. That is fine for a cache.
- **Certificates and keys** are held in memory (`emptyDir` with `medium: Memory`), never
  on a node's disk.
- nginx runs as a normal user. The pod sets the sysctl
  `net.ipv4.ip_unprivileged_port_start=0` to listen on 80 and 443, which Kubernetes treats
  as a safe sysctl.
- `service.externalTrafficPolicy: Local` keeps the visitor's address for
  `X-Forwarded-For`. With it, only cluster nodes that run an edge pod take traffic.
- The control URL must be `https`. `allowHttpControl=true` exists for a lab where the
  control server runs in the same cluster.
