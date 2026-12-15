# Security

What the software does to protect itself, and what is left to you.

## Sign-in

- Passwords: 12 characters or more (`CDN_PASSWORD_MIN`), stored with bcrypt.
- Two-factor authentication (TOTP) with one-time recovery codes; can be made mandatory.
  A code cannot be used twice.
- Rate limits: 5 attempts a minute per account and address, 20 per account, 30 per
  address; 5 a minute on the second step.
- The answer to a wrong password, an unknown address and a disabled account is the same.
- No self-registration, no password reset by email. Disabling a user or changing a
  password ends that user's sessions.
- Session cookies are `HttpOnly`, `SameSite=Lax` and, behind HTTPS, `Secure`. Every form
  carries a CSRF token.

## The panel in the browser

Every page is sent with a strict Content-Security-Policy (no inline script or style, no
third-party resources), `X-Frame-Options: DENY`, `no-store`, and HSTS over HTTPS. The
panel loads nothing from other sites.

## What users can enter

Everything that ends up in a zone, a LUA record or an nginx configuration is checked
twice: when it is entered and again when the file is generated. Addresses must be
addresses and host names host names; anything else is refused rather than escaped. This
is what stops an operator account from running code on the nameserver or the edge nodes.

## Secrets

| Secret | Stored |
|---|---|
| Passwords | bcrypt hash |
| Certificate private keys, two-factor secrets | encrypted with the app key |
| Recovery codes | SHA-256 hash |
| Node tokens | SHA-256 hash; shown once |
| PowerDNS API key | environment of the panel and of PowerDNS |

## Edge nodes

- Agents only make outgoing HTTPS calls. An edge node has no management port.
- A token identifies one node. It can only fetch the edge configuration (including the
  certificates, which the node needs) and report status. *New token* replaces it at once.
- The agent refuses a control URL without `https` unless told otherwise.
- A configuration nginx rejects is rolled back and reported in the panel.
- The containers run as a normal user and without capabilities; in the Helm charts also
  with a read-only root filesystem.

!!! warning "An edge node holds your private keys"
    Whoever controls an edge node can read the certificates' private keys and see
    visitors' traffic. Choose providers accordingly, and rotate the node token and the
    certificates when a node is compromised.

## Left to you

- **Publish the panel over HTTPS only**, preferably not to the whole internet: an ingress
  with an allow-list, a VPN or an identity-aware proxy in front.
- **Protect the PowerDNS API.** The chart's NetworkPolicy allows only the panel; it needs
  a network plugin that enforces policies.
- **Back up** the panel's database and the app key together.
- **Lock down the origin** so it only accepts your edge nodes.
- Set `CDN_TRUSTED_PROXIES` to the addresses of your ingress if they are not in a private
  range; otherwise rate limits and the audit log see the proxy's address.

Found a security problem? Please report it to the maintainer privately rather than in a
public issue.
