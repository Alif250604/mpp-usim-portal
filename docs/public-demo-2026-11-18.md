# Temporary public demo (18 November 2026)

Decided by the researcher on 18 Nov 2026: a **temporary public demo**, not a real deployment. There is no server, domain or SMTP account yet (see [deployment-guide.md](deployment-guide.md) for the real deployment).

## What runs

| Part | Detail |
|---|---|
| App | Laptop staging copy, commit `694c4bd`, Apache 2.4.58 + PHP 8.4.27, `APP_ENV=production`, `APP_DEBUG=false` |
| Database | `mpp_usim_portal_uat` on MariaDB 11.4.13 (:3307): fictional UAT accounts only |
| Public address | A Cloudflare quick tunnel (`cloudflared` 2026.10.7, SHA-256 checked against the release notes) to `https://localhost:8443`. The address is random (`https://….trycloudflare.com`) and **changes every time the tunnel restarts** |
| E-mail | Sent to the local catcher on port 2526 only. **No real e-mail leaves the laptop** |

Checked through the public address on 18 Nov 2026: sign-in page 200 over HTTPS with HSTS and the CSP; form actions use the public HTTPS address; `/.env` 404; a forged Host header 403; a UAT student signs in and sees the UAT programs.

## Limits

- The laptop, both databases, Apache and the tunnel must stay on. Sleep or restart takes the site down.
- Quick tunnels have no uptime guarantee and are meant for testing.
- Every visitor reaches Apache from `127.0.0.1`, so the audit log records `127.0.0.1` as the IP, and the registration limit (10 per minute) is shared by all visitors. Sign-in limits are per account and still work.
- While the demo runs, staging only accepts the tunnel address: `https://localhost:8443` and `http://localhost:8081` are refused by the host check.
- Not for real student data.

## Start again (new address)

1. Start MariaDB 11.4, the staging Apache, the e-mail catcher and the queue worker (as in the deployment guide, staging section).
2. Run `C:\Users\alif2\Tools\cloudflared\cloudflared.exe tunnel --no-autoupdate --url https://localhost:8443 --origin-ca-pool C:\Users\alif2\mpp-staging\tls\staging.crt --origin-server-name localhost` and copy the `https://….trycloudflare.com` address it prints.
3. Set `APP_URL` in the staging `.env` to that address, run `php artisan config:cache`, then restart Apache and the queue worker.

## Stop and go back to local staging

1. Stop the tunnel (closing it takes the site offline at once).
2. Restore the saved settings: copy `C:\Users\alif2\mpp-staging\backups\staging.env.before-public-demo` back to the staging `.env` (`APP_URL=https://localhost:8443`, UAT database).
3. Run `php artisan config:cache`, then restart Apache and the queue worker.
