# LinkDesk

[فارسی](README.md) · [Download ZIP](https://github.com/Aboli0084/LinkDesk/releases/latest/download/LinkDesk.zip)

Persian RTL dashboard for multi-server PasarGuard subscription and reseller management.

## What you can do

- **Monitor servers** — Switch between an overview of all servers and individual usage and online-user counts.
- **Manage resellers** — Set access groups and per-GB prices for each reseller on each server.
- **Track subscriptions** — Find accounts nearing expiry or their data cap. Share a mobile subscription page with a QR code.

## Account visibility and time extensions

Use Show all accounts to clear filters. Owners can check the server, reseller permissions and stored and current PasarGuard IDs in the account assignment section. Confirm ownership before assigning a replacement account. Time extensions preserve usage and quota, with a 30-day shortcut and a Persian calendar.

For existing installations, back up your data and configuration, then extract the [upgrade package](https://github.com/Aboli0084/LinkDesk/releases/latest/download/LinkDesk-upgrade.zip) into the installation root.

## Reseller operations

Owners can preview reseller account visibility and open individual accounts with their own permissions. Batch migrations check destination names and groups before moving active, finite subscriptions. The source is disabled only after the destination is verified. Review incomplete operations under Operations.

Statements show balances before and after each entry, recorded rates for new sales, and dispute replies. Download the private configuration and database separately before upgrading. The schema upgrade from 11 or 12 to 13 creates a checked SQLite backup.

## Request reconciliation

Open Operations → Discrepancies to compare the previous value, requested value and current server state across all panels. Unreachable or mismatched identities remain unverified. Only eligible, confirmed unapplied top-ups can be retried. Missing charges can be booked without another quota change. The original intent is recorded starting with this release.

## Installation

1. Check for PHP 8.1+ with PDO SQLite, cURL, mbstring, OpenSSL and sessions. Use HTTPS and a writable directory with working file locks. The host must allow outbound HTTPS to your PasarGuard API.
2. Extract the ZIP locally. Copy `rpanel/config.sample.php` to `rpanel/config.php`. Set the first server’s base URL and API administrator credentials in `panels.p1`. Set `owner_user` and a unique `owner_password` of at least 12 characters, or use `owner_password_hash` with PHP's password_hash. Keep the configuration private.
3. Set `data_dir` to an absolute, writable path outside the web root where possible. If using the bundled directory, enforce a complete HTTP deny rule for `rpanel/data/`, including backups and token caches. On Nginx use `location ^~ /rpanel/data/ { deny all; }` and adapt the prefix for subdirectories. Block direct requests to internal PHP files as in `rpanel/.htaccess`.
4. Upload `index.php` and the complete `rpanel/` directory, including hidden files. Open your site root to reach `/rpanel/`. For a subdirectory, open that directory's URL. SQLite is initialized automatically. Check that `/rpanel/data/index.html` returns 403 or 404 and sign in as the owner.
5. In settings, add a server and test its connection before saving. To install the app, use the browser’s install option or Add to Home Screen where supported.

## Hosting

Use any compatible PHP host. For cPanel or DirectAdmin the web root is typically `public_html`. For Plesk check the domain’s document root. **InfinityFree** is a free option to evaluate with `htdocs`. Verify extensions, file locking, access restrictions and API connectivity on your account first. Local checks covered PHP 8.3, the redirect, SQLite initialization and owner login. Live hosting, PasarGuard and Telegram integrations require separate verification.

## Support and ideas

[Report a bug](https://github.com/Aboli0084/LinkDesk/issues/new?template=bug.md) with your PHP version and the steps to reproduce it. Keep credentials, subscription URLs and database files private. If you use LinkDesk, you can support the project with a star.

[Suggest an improvement](https://github.com/Aboli0084/LinkDesk/issues/new?template=idea.md) or [email your idea](mailto:abolfazleking00@gmail.com?subject=LinkDesk%20idea). Tell us what you are trying to do and how the change would help. We review proposals and prioritize the most useful ideas for development.

Third-party notices are included for [Vazirmatn](rpanel/assets/vazirmatn-OFL.txt) and [QRCode.js](rpanel/assets/qrcode-LICENSE.txt).

Support: [abolfazleking00@gmail.com](mailto:abolfazleking00@gmail.com)
