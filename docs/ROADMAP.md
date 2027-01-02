# Development roadmap and acceptance matrix

This is a living engineering contract. Each phase should end in a real, independently verified user task; it is not a feature-completion claim. Existing NIKCMS releases are not development dependencies.

## F1 foundation
- Browser installer with explicit one-time local token, dedicated empty DB, secure hashed owner account, protected configuration, session regeneration, idle expiry, rate limiter, audited global theme setting, restricted route methods, CSRF.
- Genuine Basecoat eight local styles, Mira default, real local Lucide, Persian typography and responsive shell.
- Acceptance: fresh browser install → invalid password → valid login → preview all styles → persist selection → logout → denied admin. Direct private path and method denial. Two MariaDB versions; three browser engines; assets local, accessible and no overflow.

## F2 real editor slice
- Identity: stable UUID plus source system/revision/code, immutable source payload, technical values (including complete normalized packaging), separately managed website metadata.
- Entry import: file-size/MIME/schema checks, reject invalid values, ID and code collision detection, approved records only, read-only preview and commit guarded by snapshot/hash; identical re-import no-op, incoming versus current changes explicit. Avoid syncing local marketing edits back to Entry.
- Language record: configurable language tags, direction/label, source locale, enable/disable, display order; never add a translation selector to admin chrome.
- Translation: per product/locale draft and published revision IDs, revision version and source version; transaction compares expected previous revision, stale updates rejected; editor previews private draft, authorized owner publishes only chosen locale. Localized slug uniqueness backed by DB, canonical and reciprocal alternates published-only.
- Real task: find a fixture product → English draft → preview → publish only English. Preserve source Persian and four independent container/volume pairs. Undo by changing published pointer to prior revision, not rewriting history. No automatic external translation service until adapter and authorization selected.

## F3 shared website building blocks
- Code-owned template specification, typed fixed fields, path registry with typed record/query/parameter binding, safe links to stable IDs. Template versions are migrations, never arbitrary PHP/JS in panel.
- Pages: draft/preview/publish and history at the locale level. Header/topbar/footer/menu trees with groups, positions, stable target references and validated external URLs. Keyboard reorder support plus optional Sortable. Media library real assets: MIME detection, image thumbnails, file validation, metadata, references; no deletion while referenced.
- Branding independent of admin styling; local fonts, local logo; fixed home layout. Public pages use translated header/footer and navigation, not private draft.
- Acceptance: change a menu link and publish a localized page without code. Verify old URL redirect, no link to unpublished locale, mobile header, footer and exact design.

## F4 product website
Product listing and filters with taxonomy and source metadata, deterministic query, pagination and sorting, accessible view switch, localized URLs; detail with image gallery, packaging pairs, structured technical data, TDS/MSDS, colors, related products and consultation. No unsupported claims inferred from product names. Card classifications and detail share the historical source resolver; card labels are not fabricated marketing claims or automatically translated, and a conflicting label across historical revisions disables the affected shared facet, not the original per-product source label. DataTables for admin advanced table only after locked integration proves columns, search, filters, exports, pagination and responsive behavior.

## F5 content and customer support
Application, Project, Article, FAQ and Dealer modules with stable relations. Typed metadata: project before/after, linked products and role; application tips and actual product count. Contact/inquiry types including consultation, quote, general and dealer; validated form, rate limit, internal inbox and privacy protections. Map optional with usable list fallback. No automatic outbound messaging without configuration and approval.

## F6 advisory capabilities
Product Finder rule engine with explainable matches derived from controlled metadata, no-result consultation path, no invented performance. Color Studio is separate module after independent scope review and device color disclaimers. No generative page builder.

## F7 production readiness
- Full release regression: PHP supported host runtime, both MariaDB families, installer from extracted ZIP under Apache/LiteSpeed-compatible root, safe update migration from previous releases using isolated snapshot, database and file backup/restore, checksums, rollback and error recovery. All runtime libraries and assets local, SBOM/license inventory and lockfile audits.
- User task tests including real data only in authorized staging copy. Public speed/mobile/accessibility/SEO, screenshot review. Verify physical Safari if available. Owner visual acceptance; no deployment or data mutation on existing host during development.

## R0 recovery and execution order (2026-12-31)

The independent Next track continues from alpha.4; see [recovery baseline](RECOVERY-R0.md). First reproduce and close the observed WebKit conflict race with the same five CI gates and real-browser evidence. F2 is then split into publication/technical-version integrity (F2A) and bounded or streaming import with media, conflict reporting and scale measurements (F2B). F3 is split into connectors/languages/SEO/routes/media (F3A) and an explicit visual/UX stabilization gate (F3B). Obtain and map the private original wireframes before final F4 public design; do not copy them into the public repo. F5/F6 follow as independently accepted vertical slices; F7 includes rehearsed fresh install, isolated legacy data migration and backup/restore. All development occurs on independent Next branches/PRs. No merge into main, release, or live-host changes before explicit owner acceptance. Each milestone updates coverage and quality evidence, with no claim of release until the relevant gates pass.
