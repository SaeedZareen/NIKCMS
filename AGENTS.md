# NIKCMS Next contributor contract

This is a product codebase, not a showcase. Implement a small usable vertical slice with real data, real permissions, and a working user task before adding another module.

## Architecture
- Read README, docs/ARCHITECTURE.md, docs/PRODUCT-CONTRACT-FA.md, docs/QUALITY.md and docs/ROADMAP.md.
- Use PHP 8.5, strict types, PSR-4 namespaces, Symfony 7.4 LTS components and Twig. A dependency must have an identified purpose, license, compatibility check and lockfile. Do not mix UI frameworks or resolve dependencies in release builds.
- PHP controllers orchestrate; domain services enforce invariants; repository/service owns prepared SQL; templates are view-only. A template is a code-owned, versioned contract, never editor-provided executable code.
- Enforce authorization in service/controller boundaries regardless of visible UI. Add CSRF to every mutation; no GET mutations. Validation, contextual escape, safe URL policies, immutable history, isolated security tests. Avoid logging credentials, tokens and form contents.
- Never put a database password, setup token, production backup, personal data or original private attachments into a public repository or artifacts. Use clearly synthetic fixtures. Public document root is public/; do not make storage or vendor web-readable.
- Admin is Persian RTL, public site multilingual. Plain spaces and plain heh are preferred in Persian content. Use genuine Basecoat component markup and local Lucide icons, compact regular-weight UI. No other UI framework, no arbitrary UI redraw, no CDN. Test each of eight selectable styles.

## Evidence and reviews
- Keep tests meaningful. Do not weaken assertions to make a run green. Fix the issue; explain failed, skipped or unexecuted tests. Use test DBs and browser tasks, not production. Do not claim physical phone, deployment, legacy migration or security coverage without separate evidence.
- Unit, static analysis, dependency audit, MariaDB integration, browser screenshots/geometry, accessibility and offline request gates. Verify actual user workflows and inspect screenshots.
- Branches and PRs only; no merge, release or host deployment without owner acceptance. A migration must preserve data and have a tested recovery process. Never overwrite another branch or force push main.
