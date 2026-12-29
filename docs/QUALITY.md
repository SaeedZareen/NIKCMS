# Quality and release gates
1. Every branch change includes tests and documentation; no secrets, generated test fixtures separately marked, no production data.
2. PHP strict types, PSR-4 autoload, PHPStan, PHPUnit, composer validate/audit; npm lock and audit. No dependency resolution inside a release build.
3. PHP 8.5, two host-relevant MariaDB releases. Real browser installer against dedicated empty database; reject missing/invalid token, existing data, duplicate install. Auth uses hashed secrets, session regeneration, generic failure, rate limits, CSRF on every state change.
4. Real Chromium/Firefox/WebKit; 390/768/1440/1920 layouts; no overflow/external network/failed assets, normal weight, visible focus, label accessibility and color contrast; test all eight bundles. Explicit separation of independent publication and authorization.
5. Review visual captures and execute user task in addition to DOM metrics. No assurance of physical iPhone until tested. No silent skipping failing tests.
6. Fresh install of extracted ZIP must pass Apache document-root and protected-file checks. Legacy UPDATE gate requires schema-preserving migration from 0.6/0.8 data copies with checksums and backups; not part of this initial branch. No release label or deployment before relevant gates complete.
