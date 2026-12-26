<div align="center">

# LinkDesk

**مدیریت اشتراک‌ها و همکاران چند سرور PasarGuard در یک پنل فارسی**

Manage subscriptions, reseller pricing and server capacity from one Persian RTL dashboard.

[![Download LinkDesk.zip](https://img.shields.io/badge/Download-LinkDesk.zip-087f5b?style=for-the-badge&logo=github&logoColor=white)](https://github.com/Aboli0084/LinkDesk/releases/latest/download/LinkDesk.zip)

[دانلود مستقیم ZIP](https://github.com/Aboli0084/LinkDesk/releases/latest/download/LinkDesk.zip) · [راهنمای نصب فارسی](README.fa.md) · [English installation](#installation) · [Release notes](https://github.com/Aboli0084/LinkDesk/releases/latest)

PHP 8.1+ · SQLite · HTTPS · PWA

[![LinkDesk owner dashboard showing subscription status and two servers](dashboard.png)](dashboard.png)

<sub>پیش‌نمایش داشبورد با داده‌های نمونه · Dashboard with sample data</sub>

</div>

## مدیریت روزانه با لینک‌دسک

- **سرورها** — وضعیت همهٔ سرورها را یک‌جا ببینید یا یک سرور را برای بررسی مصرف و کاربران آنلاین انتخاب کنید.
- **همکاران** — برای هر همکار، گروه‌های مجاز و قیمت هر گیگ را به تفکیک سرور تنظیم کنید.
- **اشتراک‌ها** — اکانت‌های نزدیک به پایان حجم یا انقضا را پیدا کنید و صفحهٔ اشتراک مشتری را با لینک و کد QR در اختیارش بگذارید.

[مراحل نصب و اتصال به PasarGuard](README.fa.md) · [گزارش مشکل](https://github.com/Aboli0084/LinkDesk/issues)

## What you can do

- **Monitor servers** — Switch between an overview of all servers and individual usage and online-user counts.
- **Manage resellers** — Set access groups and per-GB prices for each reseller on each server.
- **Track subscriptions** — Find accounts nearing expiry or their data cap. Share a mobile subscription page with a QR code.

## Installation

1. Check for PHP 8.1+ with PDO SQLite, cURL, mbstring, OpenSSL and sessions. Use HTTPS and a writable directory with working file locks. The host must allow outbound HTTPS to your PasarGuard API.
2. Extract the ZIP locally. Copy `rpanel/config.sample.php` to `rpanel/config.php`. Set the first server’s base URL and API administrator credentials in `panels.p1`. Set `owner_user` and a unique `owner_password` of at least 12 characters, or use `owner_password_hash` with PHP's password_hash. Keep the configuration private.
3. Set `data_dir` to an absolute, writable path outside the web root where possible. If using the bundled directory, enforce a complete HTTP deny rule for `rpanel/data/`, including backups and token caches. On Nginx use `location ^~ /rpanel/data/ { deny all; }` and adapt the prefix for subdirectories. Block direct requests to internal PHP files as in `rpanel/.htaccess`.
4. Upload `index.php` and the complete `rpanel/` directory, including hidden files. Open your site root to reach `/rpanel/`. For a subdirectory, open that directory's URL. SQLite is initialized automatically. Check that `/rpanel/data/index.html` returns 403 or 404 and sign in as the owner.
5. In settings, add a server and test its connection before saving. To install the app, use the browser’s install option or Add to Home Screen where supported.

## Hosting

Use any compatible PHP host. For cPanel or DirectAdmin the web root is typically `public_html`. For Plesk check the domain’s document root. **InfinityFree** is a free option to evaluate with `htdocs`. Verify extensions, file locking, access restrictions and API connectivity on your account first. Local checks covered PHP 8.3, the redirect, SQLite initialization and owner login. Live hosting, PasarGuard and Telegram integrations require separate verification.

## Support

[Report an issue](https://github.com/Aboli0084/LinkDesk/issues) with your PHP version and the steps to reproduce it. Keep credentials, subscription URLs and database files private. If you use LinkDesk, you can support the project with a star.

Third-party notices are included for [Vazirmatn](rpanel/assets/vazirmatn-OFL.txt) and [QRCode.js](rpanel/assets/qrcode-LICENSE.txt).
