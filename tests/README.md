# QA
- `php tests/contracts.php` runs the actual 35-route authorization manifest and request/component contracts.
- `python scripts/check.py` runs syntax/translation/source-safety gates.
- `python -u tests/e2e.py` runs Playwright with actual temporary MariaDB schemas and real PHP; the database must be a disposable local service. Required: `NIKCMS_TEST_DB_PASSWORD`; optional `NIKCMS_TEST_DB_PORT` defaults to 3306. A temporary randomized account and databases are created and dropped. Never supply production DB credentials.
- `NIKCMS_BASELINE_DIR` copies an earlier complete source tree, creates real fixture data, overlays the new source, and compares database/configuration snapshots before continuing the full scenario.
- npm and pip dependencies are pinned; axe-core runs on 104 route/language/width states. Results and synthetic screenshots are stored in test-results. Automated accessibility findings are not certification.
- On the hosted development computer only, the optional NIKCMS_TEST_BUNDLED=1 adapter can use previously provisioned isolated test runtimes. This is not a deployment requirement.
