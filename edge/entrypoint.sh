#!/bin/sh
# Edge container: nginx plus the agent that configures it. The container stops when either stops.
set -eu

CDN_DIR="${CDN_DIR:-/etc/nginx/cdn}"
CDN_CACHE_DIR="${CDN_CACHE_DIR:-/var/cache/nginx/cdn}"
CDN_CACHE_SIZE="${CDN_CACHE_SIZE:-10g}"
export CDN_DIR CDN_CACHE_DIR

mkdir -p "$CDN_DIR/certs" "$CDN_CACHE_DIR"
# An empty file is what the agent leaves when a first configuration was rejected.
[ -s "$CDN_DIR/sites.conf" ] || cp /usr/local/share/cdn/default-sites.conf "$CDN_DIR/sites.conf"

case "$CDN_CACHE_SIZE" in
  *[!0-9kmgKMG]*|'') echo "cdn-edge: CDN_CACHE_SIZE must look like 10g" >&2; exit 1 ;;
esac
echo "proxy_cache_path $CDN_CACHE_DIR levels=1:2 keys_zone=cdn:64m max_size=$CDN_CACHE_SIZE inactive=7d use_temp_path=off;" > "$CDN_DIR/cache.conf"

# Host name origins are resolved at request time with the resolvers of this container.
resolvers="$(awk '$1 == "nameserver" { print ($2 ~ /:/ ? "[" $2 "]" : $2) }' /etc/resolv.conf | tr '\n' ' ')"
[ -n "$resolvers" ] || resolvers="127.0.0.11 "
if [ -s /proc/net/if_inet6 ]; then ipv6=on; else ipv6=off; fi
echo "resolver ${resolvers}valid=30s ipv6=${ipv6};" > "$CDN_DIR/resolver.conf"

nginx -t
nginx -g 'daemon off;' &
nginx_pid=$!
/usr/local/bin/cdn-agent &
agent_pid=$!

# shellcheck disable=SC2329  # called by the trap below
stop() {
  kill -TERM "$agent_pid" 2>/dev/null || true
  nginx -s quit 2>/dev/null || kill -TERM "$nginx_pid" 2>/dev/null || true
  wait "$nginx_pid" 2>/dev/null || true
  exit 0
}
trap stop INT TERM

while kill -0 "$nginx_pid" 2>/dev/null && kill -0 "$agent_pid" 2>/dev/null; do
  sleep 2 &
  wait $! || true
done
echo "cdn-edge: nginx or the agent stopped; stopping the container" >&2
kill -TERM "$agent_pid" "$nginx_pid" 2>/dev/null || true
exit 1
