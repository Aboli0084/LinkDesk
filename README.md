# LinkDesk

**Persian RTL dashboard for managing PasarGuard subscriptions, multiple servers and resellers on PHP hosting.**

<div align="center">

[![Download LinkDesk ZIP](https://img.shields.io/badge/Download-LinkDesk.zip-087f5b?style=for-the-badge&logo=github&logoColor=white)](https://github.com/Aboli0084/LinkDesk/releases/latest/download/LinkDesk.zip)

**[دانلود مستقیم فایل ZIP](https://github.com/Aboli0084/LinkDesk/releases/latest/download/LinkDesk.zip)** · [راهنمای نصب فارسی](README.fa.md) · [English setup](#installation)

</div>

| Download | Extract | Configure | Open |
| --- | --- | --- | --- |
| [LinkDesk.zip](https://github.com/Aboli0084/LinkDesk/releases/latest/download/LinkDesk.zip) | Windows → Extract All | Copy `config.sample.php` to `config.php` in `rpanel/` | Upload `index.php` and `rpanel/`, then visit your domain |

> **نصب سریع** — فایل ZIP را دانلود و استخراج کنید. در پوشهٔ `rpanel` از `config.sample.php` یک کپی به نام `config.php` بسازید و اطلاعات سرور و رمز مدیر را وارد کنید. فایل `index.php` و پوشهٔ `rpanel` را روی هاست آپلود کنید و دامنه را باز کنید.

LinkDesk connects to existing PasarGuard servers. Set reseller access and per-server prices, track stock, and share mobile subscription pages with QR codes. Telegram notifications are optional. The dashboard uses SQLite and includes a Persian interface and PWA assets.

## Installation

1. Check for PHP 8.1+ with PDO SQLite, cURL, mbstring, OpenSSL and sessions. Use HTTPS and a writable directory with working file locks. The host must allow outbound HTTPS to your PasarGuard API.
2. Extract the ZIP locally. Copy `rpanel/config.sample.php` to `rpanel/config.php`. Set the first server’s base URL and API administrator credentials in `panels.p1`. Set `owner_user` and a unique `owner_password` of at least 12 characters, or use `owner_password_hash` with PHP's password_hash. Keep the configuration private.
3. Set `data_dir` to an absolute, writable path outside the web root where possible. If using the bundled directory, enforce a complete HTTP deny rule for `rpanel/data/`, including backups and token caches. On Nginx use `location ^~ /rpanel/data/ { deny all; }` and adapt the prefix for subdirectories. Block direct requests to internal PHP files as in `rpanel/.htaccess`.
4. Upload `index.php` and the complete `rpanel/` directory, including hidden files. Open your site root to reach `/rpanel/`. For a subdirectory, open that directory's URL. SQLite is initialized automatically. Check that `/rpanel/data/index.html` returns 403 or 404 and sign in as the owner.
5. In settings, add a server and test its connection before saving. To install the app, use the browser’s install option or Add to Home Screen where supported.

## Hosting

Use any compatible PHP host. For cPanel or DirectAdmin the web root is typically `public_html`. For Plesk check the domain’s document root. **InfinityFree** is a free option to evaluate with `htdocs`. Verify extensions, file locking, access restrictions and API connectivity on your account first. Local checks covered PHP 8.3, the redirect, SQLite initialization and owner login. Live hosting, PasarGuard and Telegram integrations require separate verification.

For the Persian walkthrough see [README.fa.md](README.fa.md). If LinkDesk helps you, consider starring the repository. When [reporting an issue](https://github.com/Aboli0084/LinkDesk/issues), omit credentials, subscription URLs and database files.

Third-party notices are included for [Vazirmatn](rpanel/assets/vazirmatn-OFL.txt) and [QRCode.js](rpanel/assets/qrcode-LICENSE.txt).
