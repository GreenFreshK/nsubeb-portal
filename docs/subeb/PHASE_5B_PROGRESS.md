# Phase 5B checkpoint
Resume at the first open stage. All work is local in portal. No Phase 6.
## A completed 2026-12-17
Read-only port, PID, log, file hash and Laravel connection checks passed. See 25_PHASE_5_DATABASE_STABILISATION_REPORT.md. No migrations. Original offline, replacement running. Next B, backup and restore, lifecycle and grants. No approval needed for scoped verification.
## B verified on dedicated local build
tools/phase5b-db.php backup made restore5b5d15bbca28.sql, restored 39 matching tables, read 8 staff. SQL shutdown, PID 18252 restart, CHECK, FK rejection, migrate, two db:seed and four concurrent registrations passed. Changed config/database.php, tools/database.ps1 and verify-install.php. No schema changes. Original untouched. MariaDB upgrade remains open. Next C hierarchy and policies. No approval pending.
## C implemented and targeted test passed
000001_scope, Scope.php, Registry, RegistryView, Directory, OrganisationChange, EducationAdmin, routes, dashboard and policy views. PhaseBTest 12 assertions. DB active. Immediate structural history, scheduled policies. Next D definitions. No approval needed.
## D core controls verified
000002_definitions, Library, Education, config, registration and library views. PhaseBTest C+D passed 30 assertions. Plain text issued versions and role inbox, scoped choices and help. Rich layouts and additional field tests pending. Dedicated DB active. Next E queue.
## E recovery test passed, scale verification running
000003_import, ImportQueue.php, Sheets, import-worker, progress and directory views, bulk-benchmark, PhaseBTest. 3 tests 67 assertions. Simulated validation/row/transaction/status failure and revoked grants. 100 and 1000 passed. Check storage/b-benchmark.txt for 5000/10000. DB active. Next F reporting. No approval pending.
## F tested report pairs
History.php, Education, EducationAdmin, Sheets, directory controls and PhaseBTest. 232 assertions passed on 19 Excel/PDF pairs plus transfer-date access. No migration. Dated support restricted to listed reports. Next G dashboards. Dedicated DB online.
## G core controls tested
000004_presentation, RegistryView, EducationAdmin, Sheets, index, PhaseBTest. Scoped dashboard/fields 15 assertions passed. Role widget UI pending browser. DB active. H security, browser and concurrency next.

## H regression verified, browser blocked
Dedicated phase5-db online. No new migration. PhaseBTest, RegistryTest, EducationAdmin locking read, Scope boundary, ImportQueue, Sheets, progress UI, import-worker, expiry-notices, overlap, race and secure browser tools. storage/b-final.txt passed 40 tests 830 assertions, including 101-row four-page PDF. Fresh migration and double seed verified nsubebcheck0ce56830. Final restore matched 47 tables. See 27 for volume and concurrency. Both sandboxed browsers timed out. Next I evidence and open issues.
## I report issued, acceptance withheld
Updated 06, 08, 10, 13, 19-25, configuration register and standard, AGENTS, 26-28 and production readiness. No migration or further DB change. Resume H with sandboxed browser on an environment that permits renderer execution. Then verify outstanding controls listed in 26-28 and update 08. Approval needed for production decisions in 13. Original remains offline, dedicated DB online. No Phase 6.
