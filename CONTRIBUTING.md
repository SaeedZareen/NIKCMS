# Development contract

1. Open a scoped issue with acceptance criteria and a safe reproduction. Use synthetic data, not a customer's database.
2. Start a branch from current main. Preserve stable route names, schema revisions and existing data unless an explicit migration is approved.
3. Keep controllers thin, validate input at the HTTP boundary, put business/persistence operations in services, and register modules through the composition root. Do not query the database in a module constructor.
4. Use Bootstrap RTL/LTR native interactive components, shared UI components, and design tokens. No hardcoded brand colors in the administration. Every new translation key belongs in every language file.
5. Tests are gates, not suggestions: route/security contracts, PHP/JS syntax, real MariaDB integration, browser layout, accessibility, and actual overlay upgrade. A failed or skipped acceptance job blocks package generation.
6. Review PR changes and CI artifacts. Merge only with passing checks and product acceptance. Pin new dependencies and retain license notices. Dependabot PRs require the same review and tests; no auto merge.
7. For a release, update VERSION once, merge to main, then run NIKCMS CI with publish_release enabled to create versioned GitHub Release assets after all gates pass. Release will fail if the tag already exists; don't replace published artifacts. Do not auto-deploy to a hosting account.
8. cPanel users use the verified UPDATE ZIP after backing up; no CLI, SSH or npm required on the host.

Local test setup: Python dependencies in tests/requirements.txt; npm ci --ignore-scripts; Playwright Chromium; PHP with pdo_mysql, mbstring and fileinfo; a disposable loopback MariaDB with root access for creating randomized temporary fixture schemas. Set NIKCMS_TEST_DB_PASSWORD and NIKCMS_TEST_DB_PORT (test service only), then python -u tests/e2e.py. See tests/README.md.
