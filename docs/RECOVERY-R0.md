# R0 alpha.4 recovery

This branch is an independent continuation of `next/catalog-history-media` at `7137170e9f599885a4b844d2f49828398ab69558`. No production data, legacy migration, deployment, main-branch merge, or release is in scope. The product owner approved the recovered development plan on 2026-12-31; milestone order remains foundation recovery, catalog integrity and scale, site connector, public templates, content modules, advisory modules, and production readiness.

## Reproduced from baseline CI evidence

[Run 52706042560](https://github.com/SaeedZareen/NIKCMS/actions/runs/52706042560) had four passing gates and one failing WebKit gate. The existing PDF republish synchronization commit is already present. The new failure is `site-flow.mjs` stale edit expected HTTP 409 but received 200.

The failed WebKit trace (artifact `18221967628`) shows two form submissions at essentially the same time, both with revision 1:

- Browser's legitimate draft (`Über uns neu`, slug `unternehmen`) started at 07:50:56.335Z, returned 409.
- Synthetic stale API edit (`Stale`, slug `stale`) started at 07:50:56.338Z, returned 303 and its redirect was followed to a 200. The failure screenshot and snapshot show the legitimate browser request's stale-record error.

The two operations raced, and the synthetic request won. A Playwright click is not a database commit barrier. This does not demonstrate a defect in the server's version lock; it demonstrates that the test did not actually wait for the first edit to commit. The intended assertion remains 409.

## Recovery change and acceptance

- Wait for the matching POST response and the resulting document for site form mutations. For draft saves, require the server-rendered revision to advance by exactly one before the next request.
- Reject stale edit without following redirects (assert the literal 409 plus conflict message). Reload the editor and verify the legitimate title, slug, body, revision and two history rows survive; verify the previous published page still serves, and both new draft and rejected stale slug remain inaccessible anonymously. Keep all existing publication, redirect, rollback, media, locale, and access assertions.
- Enable the existing five CI gates on independent `next/**` branches; this avoids changing the base branch to trigger CI. No relaxation of checks or retries.
- Before labeling recovery validated, all five gates must pass on the same recovery commit. Review actual full browser screenshot artifacts and repeat the previously failed WebKit gate on an independent run before proceeding to F2. Local static syntax checks do not establish database/browser acceptance. CI remains the required proof where the development computer does not provide PHP 8.5 and MariaDB.

## Verified result (2026-12-31)

Recovery commit `f7bea74aa760fe71a3bb2e74f5f9f3d409212ce0`: [CI run 52933783408](https://github.com/SaeedZareen/NIKCMS/actions/runs/52933783408) passed all five jobs, and [independent WebKit rerun](https://github.com/SaeedZareen/NIKCMS/actions/runs/52933783408/job/163888183279) passed. 19 screenshot artifacts from each of Chromium, Firefox and WebKit, plus 19 from the WebKit repeat, were manually inspected (76 total). The first WebKit product screenshot captured the gallery box before the lazy image was decoded; repeat showed the image. F2A adds an explicit image-load and decode gate. This is technical test acceptance of alpha.4, not final design approval or production/legacy deployment acceptance.
