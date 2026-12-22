# Deployment and pilot preparation

This is a preparation plan only. Public deployment, real-data onboarding and any paid service need the owner's explicit approval. The production gates in PRODUCTION_READINESS_REGISTER.md must also be closed first.

## Pre-deployment checklist

1. Close the production gates: multi-factor authentication, HTTPS, supported PHP and MariaDB, dependency review, malware scanning, encrypted off-host backups, a privacy review and an independent security review.
2. Complete manual browser acceptance using guide 32 and the Phase 6 to 13 scenarios below. Attach screenshots and the reviewer's sign-off.
3. Scan printed and on-screen QR codes with at least two phone models. Confirm that each opens the verification page.
4. Set `APP_URL` to the approved public domain before issuing any real card. The QR code embeds this URL, and cards issued under a different URL would need reissuing.
5. Set the PHP `upload_max_filesize` and `post_max_size` limits to match the `library_upload_mb` policy. Decide where large video files are hosted.
6. Schedule `php tools/structure-due.php` every minute and `php tools/operations-due.php` daily. Add monitoring for both.
7. Remove or disable the development-only tools, including `tools/manual-access.php`, the benchmarks and the race scripts.

## Migration order on a fresh environment

```
php artisan migrate --force
php artisan db:seed --force
```

The migrations from `2026_12_21_000001` to `2026_12_21_000007` add the operational modules. The seeders do not overwrite existing data: rights, default role grants and starter reference values are inserted only when they are missing. After seeding, an administrator should:

- review the default role grants in Manage access
- publish a card design, an assessment scheme and an inspection checklist
- record the calendar terms with dates
- publish in-app notice templates for the operational events

## Pilot plan

- **Scope:** one LGEA with two to four schools, plus a second LGEA for a cross-authority check. Use synthetic or approved records only.
- **Roles:** an HQ administrator, a library officer, a store officer, an LGEA administrator, an inspector, two head teachers, four teachers and a learner group.
- **Duration:** two to four weeks within a single term.
- **Scenarios:**
  - Issue and verify cards, then replace and revoke them.
  - Record daily registers, including QR scanning, corrections and leave.
  - Run a full results cycle from scheme to release, plus one CBT test.
  - Write, review and resubmit lesson notes, and record diary entries.
  - Publish an e-library item and run a course from moderation to completion.
  - Complete a requisition from request to acknowledgement, plus one stock count.
  - Carry an inspection through to verified follow-up.
  - Reconcile the intelligence figures for each school against the module reports.
- **Exit criteria:** every scenario is signed off by its owner. There are no data-leak findings. Figures reconcile school to LGEA to HQ. A backup restore rehearsal passes. Support issues are triaged.

## Rollback

The application releases are file-based. To roll back:

1. Restore the previous release folder.
2. Keep the database. The migrations only add tables and columns, so older code ignores them.
3. If a database restore is unavoidable, use the latest verified backup from `tools/phase5b-db.php backup`. Reconcile records made since that backup before resuming.

Do not run `migrate:rollback` on data that matters. The `down` methods drop tables.

## Phase 6 to 13 browser scenarios to add to guide 32

| Area | Role | Scenario |
|---|---|---|
| Cards | School administrator | Issue one card, issue in bulk, print the PDF, replace and revoke, then verify publicly on a phone |
| Attendance | Teacher, then head | Mark a class register, scan a card, request a correction, approve it as the head, then view the weekly report |
| Results | Teacher, head, learner | Enter scores and upload the template, submit, approve and release, then view the learner's report card |
| Curriculum | Head, teacher, LGEA | Adapt a scheme, write a note from it, return and resubmit it, record a diary entry, then view coverage |
| Learning | Library officer, teacher, learner | Publish an item, moderate a course, assign it, complete a lesson and submit an assignment |
| Store | School, store officer, LGEA | Requisition, approve, issue serial numbers, acknowledge and count |
| Inspection | HQ, inspector, LGEA, school | Schedule, record on a phone, add a finding, review, resolve and verify |
| Intelligence | LGEA, HQ | Filter by term and classification, export, and change the layout at the LGEA |
