# XCIV Courier — production deploy

Deploys to **xcivcourier.com** over SFTP (GitHub Actions).

## Secrets

| Secret | Purpose |
|--------|---------|
| `FTP_SERVER` | SFTP host |
| `FTP_USERNAME` | SFTP user |
| `FTP_PASSWORD` | SFTP password |
| `FTP_REMOTE_PATH` | WordPress root on the server |

## What ships

- `wp-content/themes/xciv-courier/`
- `wp-content/plugins/xciv-courier-core/` (`node_modules/` removed before upload)

Push to `main` (or run **Deploy to xcivcourier.com** via workflow_dispatch).

## Local

XAMPP: `http://localhost/xciv-courier`
