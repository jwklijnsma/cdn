# How it works

## The control server

A Laravel application. Its database holds everything: users, providers, edge nodes,
websites, records, certificates. PowerDNS and the edge nodes are derived from it and can
be rebuilt from it at any time.

## DNS sync

After every change, and every five minutes, the panel reconciles a zone:

1. build the wanted record sets from the database (`ZoneBuilder`);
2. read the zone from PowerDNS;
3. send only the difference in one `PATCH`: record sets that are gone first, then the
   changed ones. The `SOA` and the zone's `NS` records are left to PowerDNS.

A failed sync is shown on the website (*Not synced*) and retried by the scheduler.

Proxied names become `LUA` records built by `LuaRecord`: `ifurlup` with the addresses of
the edge nodes that are *Active* and have an address.

## Edge sync

Every agent calls one endpoint, `POST /api/edge/v1/sync`, every 15 seconds:

```json
{ "agent_version": "0.1.0", "applied_version": "e269d2…", "nginx_ok": true, "error": "", "purge_ack": 12 }
```

The answer holds the version of the current configuration and, only when the agent runs
another version, the nginx configuration and the certificates. It also lists the URL
purges the agent has not acknowledged yet.

The agent writes the files, runs `nginx -t`, reloads, and reports the result on its next
call. When the test fails it puts the previous files back.

The nginx configuration is rendered centrally (`NginxConfig`): one `server` block per
proxied host name, an `upstream` with the origin addresses, and the cache settings of the
website.

## The cache key

```text
<epoch>|<scheme>|<host>|<request URI>
```

*Purge everything* raises the website's epoch. A URL purge sends the MD5 of the key, which
is the name of the cache file on the edge node, and the agent removes that file.

## Repository layout

| Path | What |
|---|---|
| `app/`, `resources/`, `routes/` | the panel |
| `app/Services/Dns` | PowerDNS client, zone builder, LUA records |
| `app/Services/Edge` | nginx renderer, edge configuration |
| `edge/` | edge image, agent, VM installer |
| `charts/` | Helm charts `cdn-control` and `cdn-edge` |
| `deploy/` | Docker Compose setup |
| `tests/` | unit and feature tests, `tests/e2e` end-to-end |
