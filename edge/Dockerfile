# syntax=docker/dockerfile:1
# cdn-edge: nginx (unprivileged) and the agent that keeps it in step with the control server.
# Build from the repository root: docker build -f edge/Dockerfile .
FROM nginxinc/nginx-unprivileged:stable-alpine

ARG APP_VERSION=dev
LABEL org.opencontainers.image.title="cdn-edge" \
      org.opencontainers.image.description="Edge node of the self-hosted CDN: caching reverse proxy configured by the control server" \
      org.opencontainers.image.source="https://github.com/jwklijnsma/cdn" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.version="${APP_VERSION}"

USER root
# hadolint ignore=DL3018
RUN apk add --no-cache curl jq \
 && rm -f /etc/nginx/conf.d/default.conf \
 && mkdir -p /etc/nginx/cdn/certs /var/cache/nginx/cdn /usr/local/share/cdn \
 && chown -R 101:101 /etc/nginx/cdn /var/cache/nginx

COPY edge/nginx.conf /etc/nginx/nginx.conf
COPY edge/default-sites.conf /usr/local/share/cdn/default-sites.conf
COPY --chmod=0755 edge/cdn-agent.sh /usr/local/bin/cdn-agent
COPY --chmod=0755 edge/entrypoint.sh /usr/local/bin/cdn-edge-entrypoint

USER 101
VOLUME ["/var/cache/nginx"]
EXPOSE 80 443
STOPSIGNAL SIGTERM
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s CMD curl -fsS http://127.0.0.1/.cdn/health >/dev/null || exit 1

ENTRYPOINT ["cdn-edge-entrypoint"]
