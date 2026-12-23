<div align="center">
  <img src="./icon.jpg" alt="Off-Site Backup Sync Icon" width="110" height="110" style="border-radius: 18px;" />
  <h1>Off-Site Backup Sync</h1>
  <p>
    A Pterodactyl Blueprint extension that automatically syncs local server backups to <strong>AWS S3</strong>, <strong>Backblaze B2</strong>, or <strong>Google Drive</strong> via Laravel Scheduler, complete with <strong>streaming chunked uploads</strong>, <strong>per-server auto-sync toggles</strong>, and <strong>live upload status indicators</strong> directly in the Backups tab.
  </p>

  <p>
    <img src="https://img.shields.io/badge/Version-1.0.0-06b6d4?style=for-the-badge" alt="Version 1.0.0" />
    <img src="https://img.shields.io/badge/Blueprint-beta--2026--08-6366f1?style=for-the-badge" alt="Blueprint Target" />
    <img src="https://img.shields.io/badge/License-MIT-10b981?style=for-the-badge" alt="MIT License" />
  </p>
</div>

---

## ✨ Features

- **☁️ Multi-Provider Off-Site Storage**
  - Supports **AWS S3**, **Backblaze B2** (S3-compatible API with AWS Signature V4), and **Google Drive** (OAuth2 REST API v3).
  - Organizes remote archives automatically into clean per-server folders (`<prefix>/<server-slug>/<timestamp>_<backup-name>_<uuid>.tar.gz`).

- **⏰ Automated Laravel Scheduled Sync (Zero Manual Crontab)**
  - Registers the `offsitebackupsync:sync` Artisan command natively into Pterodactyl's built-in Laravel scheduler (`everyFiveMinutes()`), requiring **no manual crontab configuration**.
  - Automatically retries failed uploads up to 3 times and supports configurable maximum file size limits.

- **⚡ Memory-Safe Streaming & Multi-Node Support**
  - Streams `.tar.gz` archives directly to S3/B2 via cURL and uploads to Google Drive in **8 MB resumable chunks**, preventing PHP memory exhaustion on large game server backups.
  - Reads local Wings archives directly from `/var/lib/pterodactyl/backups` or falls back to signed Wings JWT downloads on multi-node setups.

- **📊 Live Upload Status Indicators in the Backups Tab**
  - Displays real-time sync status badges (`Synced`, `Uploading...`, `Queued (Auto-Sync)`, `Failed`, `Skipped`) for every backup directly inside each server's **Backups** tab.
  - Includes per-server **Auto-Sync ON/OFF** toggles and one-click **Sync Now / Retry / Re-Sync** buttons.

- **🛠️ Admin Configuration & Connection Tester**
  - Configure storage credentials, remote folder prefixes, sync policy (`Sync All Servers` or `Opt-In Only`), test connections, and inspect recent sync logs from the Admin Area.

---

## 📋 Requirements

- **Pterodactyl Panel** (`v1.11+`) with standard Laravel scheduler cron job active (`* * * * * php /var/www/pterodactyl/artisan schedule:run`)
- **Blueprint Framework** (`beta-2026-08` or compatible)
- **PHP `curl` extension** enabled
- Credentials for **AWS S3**, **Backblaze B2**, or **Google Drive API (OAuth2)**

---

## 🚀 Installation

1. Download the latest `offsitebackupsync.blueprint` file from the [Releases](https://github.com/DeluzeKitsuu/offsitebackupsync/releases) page.
2. Upload `offsitebackupsync.blueprint` to your Pterodactyl root directory (`/var/www/pterodactyl`).
3. Navigate to your Pterodactyl directory and install the extension using Blueprint:
   ```bash
   cd /var/www/pterodactyl
   blueprint -install offsitebackupsync