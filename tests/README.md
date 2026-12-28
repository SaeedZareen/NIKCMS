# QA
- `php tests/contracts.php` runs the actual 35-route authorization manifest and request/component contracts.
- `python scripts/check.py` runs syntax/translation/source-safety gates.
- `python -u tests/e2e.py` runs Playwright with actual temporary MariaDB schemas and real PHP; the database must be a disposable local service. Required: `NIKCMS_TEST_DB_PASSWORD`; optional `NIKCMS_TEST_DB_PORT` defaults to 3306. A temporary randomized account and databases are created and dropped. Never supply production DB credentials.
- `NIKCMS_BASELINE_DIR` copies an earlier complete source tree, creates real fixture data, overlays the new source, and compares database/configuration snapshots before continuing the full scenario.
- npm and pip dependencies are pinned; axe-core runs on 104 route/language/width states. Results and synthetic screenshots are stored in test-results. Automated accessibility findings are not certification.
- On the hosted development computer only, the optional NIKCMS_TEST_BUNDLED=1 adapter can use previously provisioned isolated test runtimes. This is not a deployment requirement.

## 0.6.0 confidence checkpoint

After vendor/package generation, the existing e2e suite checks the extracted FULL and UPDATE archives. `tests/visual-contract.js` measures rendered geometry in the browser, with screenshots and JSON results. `tests/release_smoke.py` independently tests the real package using a persistent browser profile without request interception. Set `NIKCMS_SMOKE_BROWSER` to chromium, firefox, or webkit; with `NIKCMS_PREVIOUS_ZIP` pointing to the verified 0.5.1 FULL archive it runs the warm-cache UPDATE-only scenario. All tests use disposable loopback databases, never the demo host.

## 0.7.0 page builder and media
The same CI gates additionally test the additive 004 migration from an actual installed 0.6.0 package, typed page content and media MIME/authorization, reorder/duplicate/remove, public access only via a published reference, archive and draft isolation.
