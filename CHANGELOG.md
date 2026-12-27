# Changelog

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
