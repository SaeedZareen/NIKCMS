# Changelog

## 0.8.0 — Structured product catalog
- Source-aligned NIKSA Entry 4.1 schema 2.0 adapter; approved-only atomic import with staging, preflight, version and identity conflicts, idempotency, and media validation.
- Versioned catalog configs and product revisions, Basecoat tabbed editor, archives, real option/field lists and role permissions.
- Independent container/fill amount pairs with equivalent-unit duplicate rejection; typed gallery, shades, technical fields, FAQ, documents and related product IDs.
- Additive migration 005; preserve 004 and earlier data.


## 0.6.0 — Confidence checkpoint
- Center all table headers and values independently of sort affordances; preserve direction for technical values. Standardized centered Basecoat controls, cards, fact grids, field alignment and responsive tabs.
- Direct row action button groups avoid clipped menus in responsive table scroll containers.
- Add rendered DOM geometry checks, route and interaction screenshots at mobile/laptop/wide sizes, and independent browser smoke gates for Chromium, Firefox and WebKit.
- Verify a warmed browser profile upgrades from the exact 0.5.1 package with no stale asset paths or record/config changes. Existing database schema and modules remain unchanged.

## 0.5.1 — cPanel deployment and responsive corrections
- Runtime files use a new content-addressed directory, with all relative dependencies retained. The installer refuses partial asset packages rather than mixing old and new UI files.
- Package entries carry a release-specific timestamp; acceptance tests exercise the extracted FULL and UPDATE archives, not just the repository checkout.
- Contain DataTables and translated navigation on narrow and resized viewports; preserve the Basecoat Mira design.

## 0.5.0 — Basecoat only
- Complete replacement of the prior frontend framework with native Basecoat UI 1.5.2, Mira style pack, local Tailwind compilation and real Lucide SVGs. No previous framework CSS, JavaScript, or icon font is loaded or packaged.
- Real Basecoat sidebar, tabs, dropdowns, navigation menu, native dialogs/sheets, form controls, cards, badges and table surfaces. DataTables remains solely the data engine; its visible controls are Basecoat and no Bootstrap adapter is distributed.
- Preserve the 35-route permission contract, 003 schema, multilingual content/white-label settings and offline cPanel deployment.

## 0.4.1 — Compact professional UI review
- Unified 13px regular-weight administration, 12px labels, 32px desktop controls, restrained 18px page titles and a compact, light native sidebar.
- Compact DataTables toolbar, aligned separate columns, logical RTL responsive control, row details, restrained zebra and header styling.
- No database or permission changes; versioned assets invalidate the rejected 0.4.0 UI caches.

## 0.4.0 — proposed foundation refactor
- Single VERSION source and repeatable cPanel packaging.
- HTTP Request/Input/Runtime/Route boundaries. Separate installation, migration gate and error responder.
- Typed composition context and module contract; split administration into authentication, dashboard, settings and accounts modules. Account persistence and transaction handling in a service.
- Preserve all 35 registered routes and permission declarations; validate revision integers and boolean inputs exactly.
- Unified native Tabler UI 1.8.6 (Bootstrap 5), four locales, full local Tabler icon font, responsive sidebar, modals, cards and forms.
- DataTables 2.3.8 with SearchBuilder, Responsive, ColReorder and Buttons; copy, CSV, Excel and print. Runtime dependencies bundled with integrity manifest.
- Shared Bootstrap tab and bound form component implementations. Existing draft, locale, design and layout contracts retained, unchanged database schema 003.
- Real CI matrix, explicit Pull Request upgrade regression, access control contract test, deterministic checksums, release only by explicit main-branch dispatch after all gates pass, Dependabot suggestions.
- Local installation key remains per deployment; no fixed setup secret in Git.

## 0.3.1 — first repository baseline
- Four locales, multilingual content and layouts, design controls, responsive shell, versioned draft/publish, local third-party assets.
- Safe public import and portable integration smoke test.

## 0.7.0
- Typed page-builder blocks and media library; additive schema 004; published-reference media access and immutable history.
