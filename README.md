# NIKCMS Next — catalog connector development

**Development branch; not an update to NIKCMS 0.6/0.8.** An independently implemented modular monolith; existing releases and data remain untouched. PHP 8.5, MariaDB 10.11/11.4, Symfony components, Twig, Basecoat 1.5.2, local assets. Public content is multilingual; the administration is Persian only.

- [Product contract (FA)](docs/PRODUCT-CONTRACT-FA.md)
- [Architecture and decisions](docs/ARCHITECTURE.md)
- [Implementation coverage](docs/COVERAGE.md)
- [Empty catalog schema fixture](docs/fixture-schema.json)
- [Foundation security and quality gates](docs/QUALITY.md)
- [Catalog slice scope (FA)](docs/CATALOG-SLICE-FA.md)

## Developer build
Composer and Node run **only** on the development machine or CI. Use PHP 8.5, Composer 2, Node 24, MariaDB 10.11 or 11.4. Do not copy production data or secrets to GitHub. Install from lockfiles with `composer install`, `npm ci --ignore-scripts`, then `npm run build`. The app's document root is **public/**, not the repository root. Create a dedicated empty database and a strong single-use setup token in `storage/setup-token.txt` (minimum 32 characters); the installer refuses nonempty databases. Use the browser at `/index.php?r=/install`. For development run `php -S 127.0.0.1:8085 -t public`. Production deployment packaging and legacy migration require their own gates; do not install this alpha over an existing host.

## Fresh-install test package
CI creates a locked, deterministic ZIP containing only runtime files and verifies it against a fresh database under Apache. The package is for engineering evaluation, not an update or production release. See [installation guide (FA)](docs/INSTALL-FA.md).
