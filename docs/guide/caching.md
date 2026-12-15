# Caching and purging

## What is cached

With caching on, an edge node keeps successful `GET` and `HEAD` responses.

- The origin decides how long with `Cache-Control` or `Expires`. Without those headers the
  **default time** of the website applies (one hour unless you change it).
- A response that sets a cookie is never cached. Neither is a request with an
  `Authorization` header.
- When the origin is down or answers with a 5xx error, the edge serves the copy it has,
  even an expired one.
- Every response carries `X-Cache`: `HIT`, `MISS`, `EXPIRED`, `STALE` or `BYPASS`.

Each edge node (and each replica of a Kubernetes edge) has its own cache.

## Purging

**Purge these URLs** removes exact URLs, query string included, from every edge node. It
takes up to one sync interval (15 seconds). Both the `http` and the `https` copy go.

**Purge everything** changes the cache key of the whole website at once: every request is
a miss until the cache is warm again. The old objects are not deleted but can no longer be
found, and age out.

!!! note
    A URL purge removes the copy stored under the URL itself. When the origin sends a
    `Vary` header, variants other than the first may survive until they expire; use
    *Purge everything* to be sure.
