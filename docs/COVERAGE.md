# Public implementation coverage
The private product design audit is retained separately. The repository tracks only implementation contracts and synthetic fixtures, never original design attachments or company data. Implemented, tested and product-owner accepted are distinct states.

| Slice | Implementation state at alpha.4 recovery baseline | Acceptance state |
|---|---|---|
| Foundation (F1) | Secure installation, authenticated Persian administration, eight local Basecoat styles, private public entry and locked build. | Prior foundation CI passed; current complete regression is required. |
| Catalog (F2) | Entry JSON preview and import, technical source history, packaging, independent translation and immutable revision history, publication/rollback, product media per revision. | R0 alpha.4 regression passed; F2A.1 source/preview/publication integrity passed CI. F2A.2 selective conflict handling passed CI; F2B.1 synthetic scale baseline passed CI; F2B.2 resumable transport candidate is pending CI. Larger processing/media and real-data staging remain future acceptance. |
| Site connector (F3) | Fixed code-owned template registry, locale-specific content, history, navigation, shared brand and media, reserved aliases. | Partial; operational slice rather than final public design. R0 technically validated; full visual/UX acceptance remains required. |
| Public catalog (F4) | Minimal public product rendering for acceptance scenarios. | Final wireframe alignment, filtering, taxonomy, search, SEO and usability remain. |
| Content/support (F5) | Future: applications, projects, articles, FAQs, dealers, inquiry inbox. | Not accepted or implemented as full modules. |
| Advisory (F6) | Future: rules-driven Product Finder and independent Color Studio. | Pending product-data scope and acceptance. |
| Production readiness (F7) | Fresh-install test package in CI only. | Separate migration, backup/restore, staging host, security, and owner acceptance required; not a release. |

See [R0 recovery](RECOVERY-R0.md), [roadmap](ROADMAP.md), [quality](QUALITY.md), [catalog slice](CATALOG-SLICE-FA.md), [site connector](SITE-CONNECTOR-FA.md) and [catalog history/media](CATALOG-HISTORY-MEDIA-FA.md). No generic page builder. No legacy upgrade or existing-host deployment is implied.

[Catalog integrity contract (FA)](CATALOG-INTEGRITY-FA.md) records accepted technical F2A.1 evidence. [Selective import (FA)](CATALOG-SELECTIVE-IMPORT-FA.md) records validated F2A.2 scope. [Catalog scale baseline (FA)](CATALOG-SCALE-FA.md) records verified F2B.1 benchmark. [Resumable transport (FA)](CATALOG-RESUMABLE-TRANSPORT-FA.md) is the F2B.2 candidate awaiting CI.
