#!/bin/sh
# CDN edge agent: keeps the nginx on this node in step with the control server.
#
# Every few seconds it reports its state to the control server and gets back what changed:
# the nginx configuration, the certificates and the URLs to purge. A configuration that
# nginx rejects is rolled back and reported; the node keeps serving the previous one.
#
# Needs: sh, curl, jq. Settings (environment):
#   CDN_CONTROL_URL   https://cdn-control.example.net      (required)
#   CDN_TOKEN         the node token, or CDN_TOKEN_FILE with a file that holds it (required)
#   CDN_DIR           where sites.conf and certs/ live      (/etc/nginx/cdn)
#   CDN_CACHE_DIR     the proxy_cache_path of zone "cdn"    (/var/cache/nginx/cdn)
#   CDN_NGINX_TEST    command that checks the configuration (nginx -t)
#   CDN_NGINX_RELOAD  command that reloads nginx            (nginx -s reload)
#   CDN_ALLOW_HTTP    1 allows a plain http control URL (local tests only: the token and
#                     private keys would travel unencrypted)
#   CDN_CA_FILE       CA bundle for a control server with a private CA
#   CDN_ONCE          1 runs a single sync and exits (tests)
set -u

AGENT_VERSION="0.1.0"
CDN_DIR="${CDN_DIR:-/etc/nginx/cdn}"
CDN_CACHE_DIR="${CDN_CACHE_DIR:-/var/cache/nginx/cdn}"
CDN_NGINX_TEST="${CDN_NGINX_TEST:-nginx -t}"
CDN_NGINX_RELOAD="${CDN_NGINX_RELOAD:-nginx -s reload}"
CDN_CONTROL_URL="${CDN_CONTROL_URL:-}"

log() { echo "cdn-agent: $*" >&2; }
die() { log "$*"; exit 1; }

command -v curl >/dev/null 2>&1 || die "curl is not installed"
command -v jq >/dev/null 2>&1 || die "jq is not installed"

if [ -z "${CDN_TOKEN:-}" ] && [ -n "${CDN_TOKEN_FILE:-}" ]; then
  CDN_TOKEN="$(tr -d '\r\n' < "$CDN_TOKEN_FILE")" || die "cannot read $CDN_TOKEN_FILE"
fi
[ -n "$CDN_CONTROL_URL" ] || die "CDN_CONTROL_URL is not set"
[ -n "${CDN_TOKEN:-}" ] || die "CDN_TOKEN (or CDN_TOKEN_FILE) is not set"
CDN_CONTROL_URL="${CDN_CONTROL_URL%/}"
case "$CDN_CONTROL_URL" in
  https://*) ;;
  http://*) [ "${CDN_ALLOW_HTTP:-0}" = 1 ] || die "refusing a plain http control URL (set CDN_ALLOW_HTTP=1 for a local test)" ;;
  *) die "CDN_CONTROL_URL must start with https://" ;;
esac

umask 077
mkdir -p "$CDN_DIR/certs" || die "cannot write to $CDN_DIR"
WORK="$(mktemp -d)" || die "mktemp failed"
trap 'rm -rf "${WORK:?}"' EXIT
trap 'exit 0' INT TERM

applied="$(cat "$CDN_DIR/.version" 2>/dev/null || true)"
ack="$(cat "$CDN_DIR/.purge" 2>/dev/null || echo 0)"
case "$ack" in ''|*[!0-9]*) ack=0 ;; esac
nginx_ok=true
error=""

has_ipv6() { [ -s /proc/net/if_inet6 ]; }

# Replaces the certificate files in $CDN_DIR/certs with the ones in directory $1.
install_certs() {
  find "${CDN_DIR:?}/certs" -maxdepth 1 -type f \( -name '*.crt' -o -name '*.key' \) -delete
  for f in "$1"/*; do
    if [ -e "$f" ]; then cp -p "$f" "$CDN_DIR/certs/"; fi
  done
  # The nginx workers must be able to read the certificates, nobody else the keys.
  find "${CDN_DIR:?}/certs" -maxdepth 1 -type f -name '*.crt' -exec chmod 644 {} +
}

# Puts the configuration from $WORK/resp.json in place; rolls back when nginx rejects it.
apply() {
  version="$(jq -r '.version' "$WORK/resp.json")"
  new="$WORK/new"
  old="$WORK/old"
  mkdir -p "$new/certs" "$old/certs"
  find "${new:?}" "${old:?}" -type f -delete

  jq -r '.nginx' "$WORK/resp.json" > "$new/sites.conf"
  has_ipv6 || sed -i '/listen \[::\]/d' "$new/sites.conf"
  chmod 644 "$new/sites.conf"

  for id in $(jq -r '.certs // {} | keys[]' "$WORK/resp.json"); do
    case "$id" in ''|*[!0-9]*) log "skipping a certificate with an odd id"; continue ;; esac
    jq -r --arg id "$id" '.certs[$id].cert' "$WORK/resp.json" > "$new/certs/$id.crt"
    jq -r --arg id "$id" '.certs[$id].key' "$WORK/resp.json" > "$new/certs/$id.key"
  done

  if [ -f "$CDN_DIR/sites.conf" ]; then cp -p "$CDN_DIR/sites.conf" "$old/sites.conf"; fi
  for f in "$CDN_DIR"/certs/*; do
    if [ -e "$f" ]; then cp -p "$f" "$old/certs/"; fi
  done

  cp "$new/sites.conf" "$CDN_DIR/sites.conf"
  install_certs "$new/certs"

  if out="$($CDN_NGINX_TEST 2>&1)" && out="$($CDN_NGINX_RELOAD 2>&1)"; then
    applied="$version"
    echo "$applied" > "$CDN_DIR/.version"
    nginx_ok=true
    error=""
    log "configuration $(echo "$version" | cut -c1-12) applied"
  else
    log "nginx rejected the new configuration; keeping the previous one"
    log "$out"
    install_certs "$old/certs"
    if [ -f "$old/sites.conf" ]; then
      cp -p "$old/sites.conf" "$CDN_DIR/sites.conf"
    else
      : > "$CDN_DIR/sites.conf"
    fi
    nginx_ok=false
    error="$(printf '%s' "$out" | tail -c 3000)"
  fi
}

# Removes the cache files of the purged URLs. A key is the md5 nginx names the file after;
# with levels=1:2 it lives in <last char>/<the two chars before>/<md5>.
purge() {
  count=0
  for key in $(jq -r '.purge[]?.keys[]?' "$WORK/resp.json"); do
    case "$key" in *[!0-9a-f]*) continue ;; esac
    [ "${#key}" -eq 32 ] || continue
    l1="$(printf '%s' "$key" | cut -c32)"
    l2="$(printf '%s' "$key" | cut -c30-31)"
    if [ -f "$CDN_CACHE_DIR/$l1/$l2/$key" ]; then
      rm -f "${CDN_CACHE_DIR:?}/${l1:?}/${l2:?}/${key:?}" && count=$((count + 1))
    fi
  done
  latest="$(jq -r '[.purge[]?.id] | max // empty' "$WORK/resp.json")"
  [ -n "$latest" ] || latest="$(jq -r '.purge_latest // 0' "$WORK/resp.json")"
  case "$latest" in ''|*[!0-9]*) latest="$ack" ;; esac
  if [ "$latest" -gt "$ack" ]; then
    ack="$latest"
    echo "$ack" > "$CDN_DIR/.purge"
  fi
  if [ "$count" -gt 0 ]; then log "purged $count cached object(s)"; fi
  return 0
}

sync() {
  jq -n --arg agent "$AGENT_VERSION" --arg applied "$applied" --argjson ok "$nginx_ok" --arg error "$error" --argjson ack "$ack" \
    '{agent_version: $agent, applied_version: (if $applied == "" then null else $applied end), nginx_ok: $ok, error: $error, purge_ack: $ack}' \
    > "$WORK/req.json"

  # The token goes through a config file, not the command line, so it never shows up in "ps".
  printf 'header = "Authorization: Bearer %s"\n' "$CDN_TOKEN" > "$WORK/curl.conf"
  set -- --silent --show-error --max-time 30 --config "$WORK/curl.conf" \
    -H 'Content-Type: application/json' -H 'Accept: application/json' \
    --data-binary "@$WORK/req.json" -o "$WORK/resp.json" -w '%{http_code}'
  if [ -n "${CDN_CA_FILE:-}" ]; then set -- "$@" --cacert "$CDN_CA_FILE"; fi
  code="$(curl "$@" "$CDN_CONTROL_URL/api/edge/v1/sync" 2>"$WORK/curl.err")" || {
    log "control server not reachable: $(cat "$WORK/curl.err")"
    return 1
  }

  case "$code" in
    200) ;;
    401) log "the control server does not know this token (rotated or removed?)"; return 1 ;;
    403) log "this node is disabled in the control panel"; return 1 ;;
    *) log "control server answered HTTP $code"; return 1 ;;
  esac
  jq -e '.version' "$WORK/resp.json" >/dev/null 2>&1 || { log "unexpected answer from the control server"; return 1; }

  interval="$(jq -r '.interval // 15' "$WORK/resp.json")"
  case "$interval" in ''|*[!0-9]*) interval=15 ;; esac
  if [ "$(jq -r '.changed' "$WORK/resp.json")" = true ]; then apply; fi
  purge
}

interval=15
log "agent $AGENT_VERSION for $CDN_CONTROL_URL"
while :; do
  sync || interval=15
  if [ "${CDN_ONCE:-0}" = 1 ]; then break; fi
  sleep "$interval" &
  wait $!
done
