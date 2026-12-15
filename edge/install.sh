#!/bin/sh
# Installs a CDN edge node on a VM without containers: the nginx of the distribution plus
# the agent as a systemd service. Debian/Ubuntu and RHEL-family (Rocky, Alma, RHEL 9+).
#
#   sudo CDN_CONTROL_URL=https://cdn-control.example.net CDN_TOKEN=cdn_... sh edge/install.sh
#
# Run it from a checkout of the repository. Running it again updates the agent.
# The container image (see the docs) is the better tested route; use this where you
# cannot run containers.
set -eu

[ "$(id -u)" -eq 0 ] || { echo "run this as root (sudo)" >&2; exit 1; }
: "${CDN_CONTROL_URL:?set CDN_CONTROL_URL to the URL of the control server}"
: "${CDN_TOKEN:?set CDN_TOKEN to the token of this node}"
HERE="$(cd "$(dirname "$0")" && pwd)"
[ -f "$HERE/cdn-agent.sh" ] || { echo "cdn-agent.sh not found next to this script" >&2; exit 1; }

if command -v apt-get >/dev/null 2>&1; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -q
  apt-get install -y -q nginx curl jq ca-certificates
  # Debian's sample site also claims "default_server"; ours answers the health checks.
  if [ -L /etc/nginx/sites-enabled/default ]; then unlink /etc/nginx/sites-enabled/default; fi
elif command -v dnf >/dev/null 2>&1; then
  dnf install -y -q nginx curl jq ca-certificates
else
  echo "unsupported distribution: install nginx, curl and jq yourself, then run this again" >&2
  exit 1
fi

install -d -m 755 /etc/nginx/cdn
install -d -m 700 /etc/nginx/cdn/certs
install -d -m 700 -o "$(awk '$1 == "user" { gsub(";", "", $2); print $2; exit }' /etc/nginx/nginx.conf)" /var/cache/nginx-cdn 2>/dev/null \
  || install -d -m 700 /var/cache/nginx-cdn
[ -s /etc/nginx/cdn/sites.conf ] || install -m 644 "$HERE/default-sites.conf" /etc/nginx/cdn/sites.conf
install -m 755 "$HERE/cdn-agent.sh" /usr/local/bin/cdn-agent

resolvers="$(awk '$1 == "nameserver" { print ($2 ~ /:/ ? "[" $2 "]" : $2) }' /etc/resolv.conf | tr '\n' ' ')"
if [ -s /proc/net/if_inet6 ]; then ipv6=on; else ipv6=off; fi
cat > /etc/nginx/conf.d/00-cdn.conf <<EOF
# CDN edge node - written by edge/install.sh. The websites are in /etc/nginx/cdn/sites.conf,
# which the agent (cdn-agent.service) keeps in step with the control server.
proxy_cache_path /var/cache/nginx-cdn levels=1:2 keys_zone=cdn:64m max_size=${CDN_CACHE_SIZE:-10g} inactive=7d use_temp_path=off;
map \$http_upgrade \$cdn_connection {
    default upgrade;
    ''      '';
}
resolver ${resolvers:-127.0.0.53 }valid=30s ipv6=${ipv6};
server_tokens off;
include /etc/nginx/cdn/sites.conf;
EOF

umask 077
cat > /etc/cdn-agent.env <<EOF
CDN_CONTROL_URL=${CDN_CONTROL_URL}
CDN_TOKEN=${CDN_TOKEN}
CDN_CACHE_DIR=/var/cache/nginx-cdn
CDN_NGINX_RELOAD=systemctl reload nginx
EOF
umask 022

cat > /etc/systemd/system/cdn-agent.service <<'EOF'
[Unit]
Description=CDN edge agent
Documentation=https://github.com/jwklijnsma/cdn
After=network-online.target nginx.service
Wants=network-online.target

[Service]
EnvironmentFile=/etc/cdn-agent.env
ExecStart=/usr/local/bin/cdn-agent
Restart=always
RestartSec=5
# The agent only writes the nginx configuration of the CDN and removes purged cache files.
NoNewPrivileges=true
ProtectHome=true
ProtectSystem=full
ReadWritePaths=/etc/nginx/cdn /var/cache/nginx-cdn
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF

nginx -t
systemctl daemon-reload
systemctl enable --now nginx
systemctl reload nginx
systemctl enable cdn-agent
systemctl restart cdn-agent
echo "The edge node is installed. Follow it with: journalctl -u cdn-agent -f"
