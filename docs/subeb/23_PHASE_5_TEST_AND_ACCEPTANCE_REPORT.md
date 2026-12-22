# Phase 5 local acceptance record

Open for further work. Synthetic fixtures only. The original project is outside the write boundary. Tests use the isolated phase5-db directory, MariaDB on 127.0.0.1 port 3387, database nsubebdev, PHP 8.2.12 and PHPUnit 11.5.50. Set PHASE5_TEST=1 for the alternate test guard. Use tools/phase5-database.ps1 only if this isolated instance is stopped. Do not run the original database starter concurrently.

## Verification

Final regression on the isolated development instance passed 32 tests with 491 assertions in 19.319 seconds using 68 MB of PHPUnit memory. The run included FoundationTest, DesignPreviewTest, WebsiteTest and RegistryTest. See storage/phase5-tests.txt, storage/fresh-final.txt, storage/browser-final.txt, storage/browser-import.txt and storage/benchmark.txt for local evidence. The portal is not a Git checkout. The copied project documents in this folder carry active Phase 5 addenda without writing to the parent.

Additional coverage includes role archival and blocked grants, confidential issuer references, published image logo and service availability, transfer date correction, new classification and session, teacher-subject assignment, all workbook template types, school and learner contact changes, stale staff updates, expired-reference revalidation and batch ownership. Interrupting an operating system process during commit was not tested.

Fresh installation ran all migrations, seed, seed again and migrate again through tools/verify-install.php with no KEMIS data. The last fresh run produced 12 roles, 13 LGAs, 40 permissions, 124 permission links, one HQ and zero users. The separate browser database was seeded with DemoSeeder.

The global CMS test exercises publishing and configuration under the editor/reviewer split. A separate CLI fixture published a branding colour, cleared configuration and compiled views, verified it in another PHP process, withdrew and archived the test entry. This checks persistence across application processes. No OS reboot or production cache test was attempted.

RegistryTest covers names absent from seed data, cross-unit denial, appointment duration, archive and restore, history, account activation and suspension, role restrictions, confidential image access, secondary posting overlap, required evidence, class placement and progression, transfer policy snapshots, configuration changes, local presentation, spreadsheet preview and replay, dynamic group/category workbook content and supported report responses. All 19 report variants exercised Excel download responses. A response check alone does not validate every cell. Dynamic register cells were inspected separately. PDF was sampled.

## Browser

Chrome headless on loopback. The first sandboxed launch failed in the GPU process. An in-process GPU retry timed out in Runtime.evaluate. The successful CDP runs used --no-sandbox with a dedicated local profile, disabled background networking and host resolution restricted to 127.0.0.1. Do not apply that workaround to production or external content. Synthetic account passwords were rotated afterwards and the temporary credential file removed.

tools/registry-qa.mjs signed in as platform, school, HQ, area and teacher. Browser requests created a school classification, school, academic session, class, new employment group and category, permanent and contract staff, staff with the new category, teacher-subject assignment, learner placement and guardian link. It checked the new dashboard label, category filter, PDF and Excel response, archived the category and read the historical label. School requested both transfers. HQ approved and acknowledged. Area lost access, school cross-boundary access failed and teacher requests returned 403. tools/registry-sheet-qa.mjs submitted an invalid category, saw row 2, confirmed a valid staff sheet and uploaded a synthetic PNG as private evidence.

These are browser-rendered pages and same-origin form-data fetches. Most writes bypassed manual control interaction. The receiver was HQ acting with destination scope. No independent unauthorised sixth account, full keyboard/accessibility pass, real passport image, sandboxed successful run or manual native file chooser. No browser run of every template, correction, session transition, custom field update, account setup or secondary assignment. Browser screenshots precede the final calendar and correction changes.

[Staff directory](staff-desktop.png) / [Area dashboard](area-desktop.png) / [Mobile learner](learner-mobile.png)

## Measurements

tools/registry-benchmark.php inserted synthetic rows inside a rolled-back transaction. The baseline included three staff and one learner. Single local timings in milliseconds, only the listing query, exact identifier through the combined search and one grouped distribution. No network or rendering in these measurements.

| Added schools | Added people | First 20 | Search | Distribution |
|---:|---|---:|---:|---:|
|100|2,000 staff|84.95|35.88|22.75|
|100|10,000 learners|107.26|46.27|39.52|
|1,000|20,000 staff|617.50|160.78|183.63|
|1,000|100,000 learners|1646.81|680.63|515.33|

tools/registry-load.php processed 100 learner rows with zero preview issues. Preview took 1212.76 ms and confirmation 940.21 ms with an outer rollback. The first four concurrent PHP processes encountered a deadlock. After changing to person-row locks and adding transaction retries, eight workers produced eight distinct L-prefixed identifiers. This is a smoke test. No proof of sustained concurrency, crash recovery or production throughput. No representative hardware profile, percentile sampling, network load, database replicas or multi-user soak test. Re-benchmark final builds and optimise the general substring search and aggregate plan.

## Security gates

No real data, malware scanning, external transmission, independent penetration test, compliance certification or production deployment. Require MFA, dependency and patch review, HTTPS, verified password recovery, encrypted backup and tested recovery, key and log protection, file quarantine and scanning, retention and disposal controls, rate and load review, incident response, least privilege review and formal privacy assessment before real data.

## 5B retest
40 tests and 830 assertions passed with PHASE5_TEST=1. See 27 and 28. Earlier browser captures are legacy evidence only.

## 5C
See 29 for the final local suite, 30 for rollback benchmarking, 31 for independent counts and 32 for the unexecuted manual protocol.
