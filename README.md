# NIKCMS

A lightweight, modular white-label CMS for multilingual websites on shared hosting. PHP 8.2+, PDO MySQL/MariaDB, Basecoat UI 1.5.2 (Mira) RTL/LTR, JavaScript. No Composer, npm, or SSH needed on the deployment server.

**Status:** development foundation 0.6.0; the core is available, not a fully implemented product website.

## Features
- Owner/account roles, session authorization, audit and installation.
- Content drafts, revisions, publication and restoration; independent locale content.
- Configurable design tokens and fonts, a layout manager for header, topbar, navigation, footer and sidebars.
- Persian, Arabic, English and Russian; native RTL/LTR Basecoat components.
- Basecoat tables and controls with the DataTables data engine: search, conditions, sorting, paging, columns, responsive detail rows, CSV/Excel/copy/print. All runtime assets are served locally.
- NIKSA Paint layout preset; unset destinations remain unpublished.

## Installation
1. Create a dedicated empty MariaDB/MySQL database and user in cPanel. Configure PHP 8.2 or newer and HTTPS.
2. Extract a release's full cPanel package into the destination document root.
3. **Create your own setup key** in `storage/setup-key.php` via File Manager. Use this format, replacing the example placeholder with a random password of at least 24 characters:

   ```php
   <?php
   if (!defined('CORE_BOOT')) { http_response_code(404); exit; }
   return 'REPLACE_WITH_YOUR_OWN_RANDOM_24_CHARACTER_OR_LONGER_KEY';
   ```

   Never reuse a database or GitHub password. The installer will not accept a missing or invalid local key. Do not copy the placeholder literally.
4. Open `index.php?r=install`, enter the setup key, database details and a separate owner password. The installer uses a dedicated empty database and removes the setup key after successful setup.
5. Sign in at `index.php?r=admin`. Public status is initially private.

**Update:** back up site files and database, extract the UPDATE package, preserve `storage/`, document-root `.htaccess`, and the configured credentials. Never install again over existing data. The 003 schema remains unchanged, including updates from 0.4.0 and 0.4.1. The complete package uses a new content-addressed physical path under `assets/releases/` for all runtime CSS, JS, icons and fonts. Do not remove any existing files before extracting; older assets are no longer referenced. Preserve `storage/`.

## Development
- Run `npm ci --ignore-scripts` and `python scripts/vendor.py` to compile the sole Basecoat Mira stylesheet with local Tailwind CLI, and recreate pinned UI assets locally; use the complete cPanel package from CI, not a raw repository archive, for deployment. No build tool or internet connection is required by the deployed application.
- Main is the reviewed baseline; development happens in feature branches and pull requests.
- CI runs syntax, integration/browser acceptance, accessibility and release packaging checks.
- See [architecture](docs/ARCHITECTURE-FA.txt), [design contract](docs/DESIGN-SYSTEM-FA.md), and [confidence checkpoint](docs/STABILIZATION-FA.md).
- Report bugs with reproducible steps and synthetic data; never post passwords, sessions, customer data or production backups.

Third-party assets retain their respective licenses. No license grant for NIKCMS project code is implied by repository visibility.
