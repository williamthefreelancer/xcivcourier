# XCIV Courier — DreamHost deploy

Rsync deploy mirrors Super XCIV (`.github/workflows/deploy.yml`).

## Prerequisites

1. DreamHost VPS user `superxcivapp` on `vps72256.dreamhostps.com` (already used by superninetyfour.com).
2. **New domain / WP site** for XCIV Courier (not superninetyfour.com). Today the VPS home only has `superninetyfour.com`.
3. GitHub repo with Actions secrets:

| Secret | Example |
|--------|---------|
| `DREAMHOST_HOST` | `vps72256.dreamhostps.com` |
| `DREAMHOST_USERNAME` | `superxcivapp` |
| `DREAMHOST_SSH_KEY` | Deploy private key |
| `DREAMHOST_THEME_PATH` | `/home/superxcivapp/{DOMAIN}/wp-content/themes/xciv-courier` |

4. Copy Stripe / SMS Alert / Mapbox constants into the live `wp-config.php`.

## What ships

- `wp-content/themes/xciv-courier/`
- `wp-content/plugins/xciv-courier-core/` (excludes `node_modules/`)

Push to `main` (or run **Deploy** via workflow_dispatch) after secrets are set.

## Local

Continue developing against XAMPP at `http://localhost/xciv-courier`.
