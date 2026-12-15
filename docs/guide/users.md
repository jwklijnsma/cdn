# Users and roles

There is no self-registration. An administrator creates accounts under **Users**.

| Role | May |
|---|---|
| `viewer` | read everything |
| `operator` | manage websites, DNS, caching, certificates, edge nodes and providers |
| `admin` | everything an operator may, plus users and the audit log |

## The first administrator

Created on the first start from `CDN_ADMIN_EMAIL` and `CDN_ADMIN_PASSWORD` (chart:
`admin.email`, generated password in the Secret). Later, or to recover access:

```bash
php artisan cdn:user you@example.net --role=admin     # asks for the password
```

in the control container (`kubectl exec`, `docker compose exec control`). For an existing
address this sets a new password and role and signs the user out everywhere.

## Two-factor authentication

Under **Account and security**: scan the code with an authenticator app, confirm with a
code, and store the eight recovery codes. Each recovery code works once.

With `CDN_REQUIRE_2FA=true` (the chart's default) nobody gets past their account page
until they have set it up.

Lost phone and no recovery codes: an administrator uses **Users > Edit > Reset two-factor**.

## Audit log

**Audit log** (administrators) records sign-ins, failed sign-ins and every change, with the
account and address. Secrets are never written to it. Entries are kept for a year.
