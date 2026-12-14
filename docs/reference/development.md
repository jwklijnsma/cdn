# Development and tests

## The panel

PHP 8.3 or newer with the `intl`, `pdo_sqlite` and `openssl` extensions, and Composer.

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
DB_DATABASE=$PWD/database/database.sqlite php artisan migrate
DB_DATABASE=$PWD/database/database.sqlite php artisan cdn:user you@example.net
DB_DATABASE=$PWD/database/database.sqlite SESSION_SECURE_COOKIE=false php artisan serve
```

There is no build step: the stylesheet and script are plain files in `public/`.

## Tests

```bash
vendor/bin/pint --test     # code style
vendor/bin/phpunit         # unit and feature tests; PowerDNS is faked
```

The unit tests cover what must never go wrong: the generated LUA records and nginx
configuration (including hostile input), the zone builder and TOTP. The feature tests
drive the panel: sign-in, roles, DNS sync, the edge API, certificates, purging.

## End-to-end

`tests/e2e/run.sh` starts the Compose setup with a real PowerDNS, a real edge node and an
origin, drives the panel through its forms, and checks from outside with `dig` and `curl`:
records, health-checked load balancing (a dead node must not be handed out), caching,
purging, HTTPS, rollback of a rejected configuration, pause and delete.

```bash
CDN_E2E_BUILD=1 tests/e2e/run.sh
tests/e2e/run.sh logs
tests/e2e/run.sh down
```

It needs Docker with Compose, `dig`, `curl` and `openssl`, and runs in the `docker`
workflow on every pull request.

## Workflows

| Workflow | Does |
|---|---|
| `ci` | Pint, PHPUnit on three PHP versions, shellcheck, `helm lint` and schema validation of the charts |
| `docker` | builds both images, runs the end-to-end test, pushes to GHCR on `main` and releases |
| `docs` | builds this site and publishes it to GitHub Pages |
| `release`, `auto-release` | tag, GitHub release, versioned images and Helm charts |
| `automerge`, `reviewdog` | dependency updates and lint comments on pull requests |

The jobs run on GitHub-hosted runners. Set the repository variable `CDN_RUNNER` to
`self-hosted` to use runners labelled `self-hosted, projects`.
