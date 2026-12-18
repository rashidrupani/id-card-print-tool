# 🪪 ID Card Print Layout Tool

**Arrange CNIC, Driving Licence, Passport & ID card scans onto a print-ready A4 layout — free, fast, no sign-up.**

[![Live Demo](https://img.shields.io/badge/Live%20Demo-ouchh.com-2563EB?style=flat-square&logo=googlechrome&logoColor=white)]([https://ouchh.com](https://idcardprint.ouchh.com/))
[![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?style=flat-square&logo=php&logoColor=white)](https://php.net)
[![License](https://img.shields.io/badge/License-MIT-22C55E?style=flat-square)](LICENSE)
[![Developer](https://img.shields.io/badge/Dev-Rashid%20Rupani-0EA5E9?style=flat-square)](https://github.com/rashidrupani)

---

Live Demo: https://idcardprint.ouchh.com/
## What It Does

Upload a PDF or image of any identity card and instantly generate a **print-ready A4 layout** with front and back sides arranged together. Perfect for photocopying, filing, or digital archiving.

### Supported Documents
- 🪪 Pakistan **CNIC** (National Identity Card)
- 🚗 **Driving Licence**
- 📘 **Passport** biographic page or passport-size receipt
- 🏦 **NTN / STRN** cards, FBR registration cards
- 🎓 **Student / Employee / University** ID cards
- 📋 Any **CR80 / ISO ID-1** wallet-size card

---

## Features

| Feature | Detail |
|---------|--------|
| **Layouts** | Left/Right · Top/Bottom · Duplex (double-sided) |
| **Multiple copies** | Print 1–16 copies of the same card per page |
| **Duplex mode** | All fronts on page 1, all backs on page 2 |
| **Two spacing controls** | Row gap + front-to-back inner gap |
| **Export formats** | PDF (A4) · PNG (HD) · JPG |
| **Quality settings** | 72 / 150 / 300 DPI |
| **Privacy first** | Temp files auto-deleted once a day at a scheduled time |
| **No database** | Zero server-side storage |
| **Shared hosting** | Runs on any standard PHP host |

---

## Tech Stack

- **Backend:** PHP 7.4+ (Imagick preferred, GD fallback)
- **Frontend:** Vanilla HTML5, CSS3, JavaScript — no frameworks
- **Image processing:** PHP Imagick / GD
- **PDF generation:** Imagick or pure-PHP PDF builder fallback
- **Hosting:** Shared hosting compatible (Apache + PHP)

---

## Installation

### Requirements
- PHP 7.4+ (PHP 8.x recommended)
- Apache with `mod_rewrite`
- PHP extensions: `imagick` (for PDF support) or `gd`, `fileinfo`, `session`

```bash
# 1. Clone
git clone https://github.com/rashidrupani/id-card-print-tool.git

# 2. Upload to public_html/ on your server

# 3. Set permissions
chmod 750 uploads/ processed/

# 4. Enable Imagick in cPanel → Select PHP Version → Extensions

# 5. Visit your URL — no database setup needed
```

Visit `yoursite.com/api/check.php` for a server diagnostics report.

---

## Project Structure

```
id-card-print-tool/
├── index.php                  ← Main UI
├── .htaccess                  ← Security + PHP config
├── api/
│   ├── upload.php             ← File upload handler
│   ├── process.php            ← PDF extraction + normalisation
│   ├── export.php             ← Composite image builder
│   ├── clear.php              ← Session cleanup
│   └── check.php              ← Server diagnostics
├── includes/
│   ├── config.php
│   ├── validation.php
│   ├── image_processing.php
│   └── cleanup.php
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── uploads/                   ← Temp (auto-cleaned)
└── processed/                 ← Temp (auto-cleaned)
```

---

## Security Highlights

- MIME type + magic bytes validation on all uploads
- PHP injection scan in uploaded files
- Randomised storage filenames
- Direct access to uploads/ blocked via `.htaccess`
- Temp files are deleted once a day at `CLEANUP_TIME` (default 03:00, `Asia/Karachi`) – see *Scheduled cleanup* below
- Files are also deleted when you click "Clear & Delete Files" or "Start Over"

---

## Developer

**Rashid Rupani** — Full-stack developer & creative technologist

[![Website](https://img.shields.io/badge/Website-ouchh.com-2563EB?style=flat-square&logo=googlechrome&logoColor=white)](https://ouchh.com)
[![GitHub](https://img.shields.io/badge/GitHub-rashidrupani-181717?style=flat-square&logo=github)](https://github.com/rashidrupani)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-rashidrupani-0A66C2?style=flat-square&logo=linkedin)](https://www.linkedin.com/in/rashidrupani/)
[![Instagram](https://img.shields.io/badge/Instagram-rashidrupani-E4405F?style=flat-square&logo=instagram&logoColor=white)](https://www.instagram.com/rashidrupani)
[![TikTok](https://img.shields.io/badge/TikTok-rashid.rupani-000000?style=flat-square&logo=tiktok)](https://www.tiktok.com/@rashid.rupani)

---

## License

MIT — free to use, modify, and distribute. Attribution appreciated.

*Built with love by [Rashid Rupani](https://ouchh.com) · [Ouchh.com Studio](https://ouchh.com)*

## Scheduled cleanup

Exports no longer delete files. Everything in `uploads/` and `processed/` is removed once a day.

Configure in `includes/config.php`:

```php
define('CLEANUP_TIME',     '03:00');        // 24h HH:MM
define('CLEANUP_TIMEZONE', 'Asia/Karachi'); // any PHP timezone
define('CLEANUP_MIN_AGE_SECONDS', 600);     // files newer than this are kept
```

It runs two ways (safe to use both, it never runs twice a day):

1. **Automatic fallback** – the first page load after `CLEANUP_TIME` triggers it. No setup needed.
2. **Cron (exact time, recommended)** – in cPanel → Cron Jobs:

```
0 * * * *  /usr/local/bin/php /home/USER/public_html/cron/cleanup.php
```

Run `php cron/cleanup.php --force` to clean immediately.

## PDF uploads

PDFs are rendered to images **in the browser** (bundled pdf.js in `assets/vendor/pdfjs/`), so the server does **not** need Imagick or GhostScript. Page 1 = front, page 2 = back.
