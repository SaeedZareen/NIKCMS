# Changelog

## 0.4.0 — proposed foundation refactor
- Single VERSION source and repeatable cPanel packaging.
- HTTP Request/Input/Runtime/Route boundaries. Separate installation, migration gate and error responder.
- Typed composition context and module contract; split administration into authentication, dashboard, settings and accounts modules. Account persistence and transaction handling in a service.
- Preserve all 35 registered routes and permission declarations; validate revision integers and boolean inputs exactly.
- Shared Bootstrap tab and bound form component implementations. Existing draft, locale, design and layout contracts retained, unchanged database schema 003.
- Real CI matrix, explicit Pull Request upgrade regression, access control contract test, deterministic checksums, release only by explicit main-branch dispatch after all gates pass, Dependabot suggestions.
- Local installation key remains per deployment; no fixed setup secret in Git.

## 0.3.1 — first repository baseline
- Four locales, multilingual content and layouts, design controls, responsive shell, versioned draft/publish, local third-party assets.
- Safe public import and portable integration smoke test.
