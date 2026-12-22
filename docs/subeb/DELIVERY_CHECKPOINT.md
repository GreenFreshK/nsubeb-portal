# Delivery checkpoint

Updated by Claude Code. Read with HANDOVER_CURRENT.md. Each entry records verified facts only.

## Current position

- **Phase:** Marks entry and central e-learning complete locally (C31). Waiting for the owner browser review (docs/PHASE_MARKS_ELEARNING_REPORT.md section 14).
- **Owner authorisation:** On 17 December 2026 the owner authorised Phases 6 to 14 in sequence without separate approval per phase. Consequential design decisions, paid services, destructive operations, real-data onboarding and public deployment still need approval.
- **Master handover file:** `NSUBEB_MASTER_HANDOVER.md` was not found in the portal, the parent project or the user folders. Requirements are taken from `../docs/subeb/09_UPDATED_FUNCTIONAL_REQUIREMENTS.md` (R04 to R16).

## Exact next task

Latest: C50 (NSUBEB school register: 1,808 schools with official codes and wards; every earlier school and sample person retired). Before it: C48 (the real list of 1,377 public primary schools, wards in groups at /wards, every download asked first). Before it: C41 (staff email and messages). Owner prints the login cards of the two headquarters officers at /staff/logins, corrects their birth dates, and sets up Brevo (HANDOVER_CURRENT, Staff email). Earlier: owner runs `php artisan nsubeb:demo-passwords` and walks through PHASE_MARKS_ELEARNING_REPORT.md section 14. Then Phase 4B (school academic setup) or what the owner chooses.

## Checkpoint log

### C0: baseline verified, 17 December 2026
- Port 3387 listening, PID 22232, data directory storage/phase5-db.
- `PHASE5_TEST=1 php vendor/bin/phpunit`: 46 tests, 1241 assertions, OK, 3 min 39 s. Output in storage/d-baseline.txt.
- No Phase 6 code existed before this session.

### C1: Phase 6 identity cards
- Backup `storage/app/private/restore5ba05b820f3f.sql` verified 49 of 49 table checksums before migration. Output in storage/d-backup-p6.txt.
- Migration `2026_12_21_000001_operations_foundation` ran. It adds definitions, workflow_steps, id_cards and card_checks.
- OperationsSeeder added the module rights and starter reference values.
- `tests/CardsTest.php`: 3 tests, 89 assertions, OK.

### C2: Phase 7 attendance
- Backup `storage/app/private/restore5b7df9ddc1a9.sql` verified 53 of 53 table checksums. Output in storage/d-backup-p7.txt.
- Migration `2026_12_21_000002_attendance` ran. It adds attendance_registers, attendance_marks, attendance_corrections, staff_leave and calendar_closures.
- `tests/AttendanceTest.php`: 2 tests, 62 assertions, OK. It covers teacher class predicates, duplicate-safe registers, edit history, future, weekend and closure refusal, late submission, the edit window, two-officer corrections, a new status from Configuration Centre, QR card scanning, leave exclusion, missing versus absent in reports, LGEA aggregation, Excel and PDF, cross-authority denial and effective-dated weekday policy.

### C3: Phase 8 results and CBT
- Backup `storage/app/private/restore5b827c37c409.sql` verified 58 of 58 table checksums. Output in storage/d-backup-p8.txt.
- **Migration incident.** The first run of `2026_12_21_000003_results` failed at cbt_tests. Two non-null timestamp columns broke MariaDB strict defaults. `tools/phase5b-db.php migrate` still exited with code 0, so always confirm with `php artisan migrate:status`. Six tables had been created before the failure, and they were verified empty with `php tools/ops-db.php`. The four still present were dropped. The CBT time columns were changed to datetime and the migration then ran fully. No data was affected.
- `tests/ResultsTest.php`: 3 tests, 112 assertions, OK. It covers scheme validation, the one-decimal calculator (recorded zeros, ABS, missing components, ties ranked 1, 1, 3, half-up means and averages), frozen scheme versions, teacher subject predicates, Excel template round trip, behaviour and comments, the submit, return, approve and release workflow with separate officers, learner self-view only after release, reasoned revision reopening release, report card PDF and broadsheet Excel reconciliation, the session report, cross-school denial, and the CBT bank, attempt, server-side answer key, attempt limit and scaled posting to a component.
- `tinker` hangs in this environment. Use `php tools/ops-db.php <tables>` for read-only checks.

### C4: Phase 9 schemes of work, lesson notes and diary
- Backup `storage/app/private/restore5bcf3eafc254.sql` verified 66 of 66 table checksums. Output in storage/d-backup-p9.txt.
- Migration `2026_12_21_000004_curriculum` ran and was confirmed with migrate:status. It adds schemes, scheme_weeks, lesson_notes, lesson_versions, lesson_files and diary_entries.
- `tests/CurriculumTest.php`: 1 test, 52 assertions, OK. It covers central scheme validation and publication, local adaptation applying only to that school, teacher denial, a mandatory custom lesson field from Configuration Centre, prefill from the scheme week, attachment content checking with real files, submit and return with comment, resubmission keeping both versions and review dates, separate-officer approval, file access denial across schools, diary linked to the scheme week, supervisory comment, coverage at school and LGEA, and Excel export.

### C5: Phase 10 e-library and e-learning
- Backup `storage/app/private/restore5b731a6045ed.sql` verified 72 of 72 table checksums. Output in storage/d-backup-p10.txt.
- Migration `2026_12_21_000005_learning` ran and was confirmed with migrate:status.
- `tests/OperationsTestCase.php` now fails any test whose request returns a server error. Before this change, `assertSessionHasNoErrors` could pass on a 500. With the guard in place, all operations tests were rerun: 11 tests, 386 assertions, OK.
- `tests/LearningTest.php`: 2 tests. It covers two-officer publication, file content checks, audience separation, LGEA scoping, read-only items with no download, licence expiry and withdrawal blocking old links, usage counts, course moderation with return needing a comment, learners hidden until approval and class assignment, resumable progress, the shared library resource, single submission, marking range, feedback visibility, progress Excel and PDF, and cross-school denial.

### C6: Phase 11 store and inventory
- Backup `storage/app/private/restore5b55d4457d6e.sql` verified 80 of 80 table checksums. Output in storage/d-backup-p11.txt.
- Migration `2026_12_21_000006_store` ran and was confirmed with migrate:status.
- `tests/StoreTest.php`: 2 tests, 54 assertions, OK. It covers catalogue authority, receipts with serials and duplicate refusal, requisitions limited to stores on the unit path, separate-officer approval with quantity caps, transactional issue rollback on a bad serial, asset issue to the school, acknowledgement by a non-issuer, overdraw refusal, damage and serial loss, count adjustment, two-step transfer, ledger kinds, balance Excel and ledger PDF reconciliation, cross-authority denial and the approval-threshold policy.

### C7: Phase 12 inspection and supervision
- Backup `storage/app/private/restore5b69b7985d86.sql` verified 87 of 87 table checksums. Output in storage/d-backup-p12.txt.
- Migration `2026_12_21_000007_inspection` ran and was confirmed with migrate:status.
- `tests/InspectionTest.php`: 1 test, 39 assertions, OK. It covers checklist validation and versioning, inspector authority checks at scheduling, assigned-inspector-only recording, score and yes-or-no validation, the cross-module indicator snapshot, private evidence with content check, responsible-officer authority, the default deadline policy, completeness check at submission, a different reviewer, resolution by the responsible officer, verification by someone else, update history, report counts including overdue, average score, PDF, and cross-authority denial.
- All 34 operations Blade views compile and pass `php -l`. A `Summary@if` directive bug was found and fixed this way.

### C8: Phase 13 intelligence
- No migration. Layouts are stored in registry_views with kind intelligence.
- `tests/IntelligenceTest.php`: 1 test, 37 assertions, OK. It reconciles schools, enrolment by gender, staff, qualified staff, ratio, learner attendance, performance, pass rate, results pending and register completeness for a controlled new school, at school and LGEA level, with Excel and PDF. It also covers layout authority, inheritance and the default layout elsewhere, and scope denial.
- The PDF export uses a long format because the 19-column wide table was clipped on A4.

### C9: Phase 14 integration and readiness preparation
- Added `tools/operations-due.php`, the daily in-app notices for overdue actions and low stock. It was run once: exit 0, 0 events.
- Pint was applied to the new files only.
- Full suite before Pint: 61 tests, 1757 assertions, OK, 2 min 29 s. Output in storage/d-full-1.txt. Final run after Pint: 61 tests, 1757 assertions, OK, 1 min 11 s. Output in storage/d-final.txt.
- Documents written: 33 implementation report, 34 deployment and pilot plan, 35 deferred enhancements, CLAUDE.md and HANDOVER_CURRENT.md. Documents updated: AGENTS.md (appended), the configuration register, 08, the production register, 21, 10 and 06.

## Document locations, updated 17 December 2026
- The architecture brief is now `portal/docs/NSUBEB_ARCHITECTURE_BRIEF.md` and supersedes the "master handover not found" note above. The roadmap is `portal/docs/NSUBEB_PROMPT_ROADMAP.md` and phase prompts are `portal/docs/PROMPT_NN.md`.
- The Phase 1 audit reports moved from the parent `docs/` folder to `portal/docs/PHASE1_AUDIT_FULL.md` and `portal/docs/PHASE1_AUDIT_SUMMARY.md`.

### C10: Phase 2 safety rails, impersonation and Demo State v1 (17 December 2026)
- **Test database.** `nsubebtest` was created and populated from nsubebdev: 92 of 92 checksums matched. The test guards accept only nsubebtest.
- **Baseline on nsubebtest.** 61 tests, 1757 assertions, OK (storage/p2-baseline.txt). Dev audit_events AUTO_INCREMENT stayed at 147003 before and after the run.
- **Migration tool.** The old tool exited 0 on a deliberate failure. The fixed tool exits 1, and exits 2 for any other database. The temporary migration was removed, and both databases show 21 Ran with none pending.
- **Dev backup.** `storage/app/private/restore5bd27fa3c2a2.sql`, 92 of 92 checksums matched. Migration `2026_12_22_000001_impersonation` then ran on both databases.
- **Demo seed.** `nsubeb:demo-seed` ran twice on dev with identical counts. `nsubeb:demo-passwords` printed 21 rows, which were discarded unread, and refused nsubebtest with exit 1.
- **Final full suite.** 67 tests, 1887 assertions, OK (storage/p2-final.txt). Dev AUTO_INCREMENT was unchanged across the run.
- **Next task.** Roadmap Step 3, after owner acceptance.

### C11: Phase 3A admin shell (17 December 2026)
- **Inventory and decision.** The KEMIS theme (GRIYA by DexignZone, commercial ThemeForest, licence unconfirmed) was not reused. A new token-based design system was built instead. See docs/PHASE3_UI_INVENTORY.md.
- **Database outage.** Mid-phase the dedicated database on 3387 and the 8013 server were found stopped, with no shutdown entry in the server log. The database was restarted with `tools/phase5-database.ps1`. That outage exposed a second false-success path: the migrate tool exited 0 when it could not connect. A global handler set after bootstrap now exits 1.
- **Dev backup.** `storage/app/private/restore5bdf7b6284a5.sql`, 93 of 93 checksums. Migration `2026_12_23_000001_user_preferences` then ran on test and dev.
- **Demo seed.** Ran twice on dev with identical output. It publishes Demo State branding with a generated crest.
- **Bug fixes found by the new menu-link test:** /elibrary crashed for library managers (reserved word `reads`), and /elearning refused learners without a class.
- **Final full suite.** 74 tests, 2127 assertions, OK on nsubebtest (storage/p3-final.txt). Dev AUTO_INCREMENT was unchanged.

### C12: Phase 3B look, directories, one-click impersonation and the reporting core (18 December 2026)
- **Look.** The KEMIS screenshots in docs/reference/kemis were recreated in our own CSS. No GRIYA files were used. Poppins 5.3.1 (OFL) is vendored in public/vendor/poppins, and 13 Lucide icons were added to the sprite.
- **Built.**
  - Directories at /schools, /lgeas, /learners and /staff.
  - The school hero dashboard and the schools-by-LGEA table.
  - The eye-button modal (Impersonation::candidates, the reason catalog, the default-mode policy, return-to).
  - App\Reports, with PDF, Excel and CSV exports, the `reports.export` right and the audit.
- **Test database incident.** I ran nsubeb:demo-seed directly on nsubebtest outside a test transaction, and the suite then failed: FoundationTest found 16 roles instead of 12. nsubebtest was rebuilt from storage/app/private/restore5bd27fa3c2a2.sql (the Phase 2 pre-demo dev dump), migrated and reference-seeded. Phase3BTest now seeds inside its own transaction.
- **Dev.** Backup storage/app/private/restore5bfa3fb725b6.sql, 93 of 93 checksums. No migration was needed. `db:seed --force` then ran, followed by nsubeb:demo-seed twice with identical output. Branding v2 (blue) is published and v1 (green) is superseded. nsubeb:demo-passwords was not run.
- **Final full suite.** 80 tests, 2298 assertions, OK (storage/p3b-final.txt). Dev AUTO_INCREMENT 147153 before and after.
- **Next.** The owner's browser review per docs/PHASE3B_REPORT.md section 8.

### C13: Phase 4A HQ academic standards, calendar control and Nasarawa sample data (18 December 2026)
- Backup `storage/app/private/restore5b6527eeded0.sql` verified 93 checksums before the dev migration.
- Migration `2026_12_24_000001_academic_standards` ran on nsubebtest and nsubebdev (catalog columns status, midterm_starts, midterm_ends, midterm_report, vacation, resumption, short_name, age_min, age_max; table classification_levels). `migrate` reported none pending on both.
- `php artisan db:seed --force` on both added calendar.manage, calendar.reopen, subjects.manage, grading.manage, formats.manage.
- `nsubeb:demo-seed` on nsubebdev: first run retired 19 units and 24 users; counts equal docs/SAMPLE_DATA_EXPECTED.md. The second run retired nothing and added no audit rows (17276 before and after).
- Full suite: 92 tests, 2487 assertions, OK, 5 min 56 s. Output in storage/p4a-final.txt.
- Ports 3387 (PID 12228) and 8013 (PID 22420) listening; /login 200. nsubeb:demo-passwords was not run.
- Owner corrections (same day): sessions are name-only; terms record only vacation, resumption and times school opened, with start and end derived. No migration (mid-term columns left unused). Phase4ATest 13 tests, 171 assertions OK; dev re-seed idempotent (audit_events 17277 before and after; term dates unchanged). Full suite: 93 tests, 2505 assertions, OK, 14 min 21 s (machine slow at the time: artisan --help alone took 5.6 s); output storage/p4a-terms-simple.txt.
- Session delete (same day): HQ can delete an unused session with its terms; retired sessions hidden from the calendar page. Phase4ATest 14 tests, 186 assertions OK (20 min 38 s; machine slow). Full suite: 94 tests, 2520 assertions, OK, 14 min 22 s (storage/p4a-session-delete.txt).
- School types (same day): three types only (ECCE, Primary school with ECCE, Junior Secondary School); others retired. Backup storage/app/private/restore5b74206fef2e.sql verified 94 checksums before the dev re-seed. Dev re-seed moved 8 schools (school_changes rows 36-43) and retired 6 types; a second run added no audit rows (17303 before and after). Then (same day) delete buttons on all standards items with usage checks, and unused school types deleted: backup storage/app/private/restore5b769a01c184.sql verified 94 checksums; dev re-seed deleted Integrated and Special education; second run added no audit rows (17305 before and after). Full suite: 95 tests, 2550 assertions, OK, 7 min 30 s (storage/p4a-delete-full.txt). Then modals on the standards pages: full suite 95 tests with 1 failure in a new test assertion (the layout menu uses a fold-out); after correcting the assertion Phase4ATest passed, 15 tests, 231 assertions (storage/p4a-modals.txt, storage/p4a-modals-4a.txt). Then the refused-form redirect fix (StartSessionForPages) and the calendar layout: full suite 96 tests, 2578 assertions, OK, 18 min 36 s (storage/p4a-layout-full.txt).

### C14: owner follow-ups of 18 December 2026 (class subjects, generated codes, checklist report, mid-term drop, term comparison)
- Backup `storage/app/private/restore5b3b7ec24143.sql` (94 checksums) before migration 2026_12_25_000001_class_subject_status (class_subjects active, assigned_by, assigned_at). Backup `storage/app/private/restore5bff813357c9.sql` (94 checksums) before 2026_12_25_000002_drop_midterm_columns. Both ran on nsubebdev and nsubebtest; migrate:status shows none pending.
- Dev nsubeb:demo-seed first failed ("A closed period cannot be current"): the owner had closed 2026/2027 and made 2027/2028 current on dev. The seed now sets the current session and term only on a first run. Re-run OK; a second run added no audit rows (max id 147912 before and after). 18 Core and 13 Optional subjects on dev.
- tests/ClassSubjectsTest.php 7 tests OK; tests/CompareTest.php 4 tests OK. Full suite: 107 tests, 2741 assertions, OK, 12 min 38 s (storage/compare-full.txt). The curriculum cards were removed from /standards/class-subjects after that run; ClassSubjectsTest re-run OK, 7 tests, 113 assertions (storage/cs-after-removal.txt).
- Not done, awaiting the owner: deleting the 10 retired test schools (see HANDOVER). nsubeb:demo-passwords was not run.

### C15: owner follow-ups of 18 and 19 December 2026 (class subjects per level, sessions, grading, result formats, comment results)
- Class subjects per class level (table level_subjects) and the assign form: backup `storage/app/private/restore5ba71ea3eafd.sql`. Sessions without records can be deleted without a reason. /standards/calendar shows 5 sessions a page.
- Database restart after the computer restarted: see HANDOVER_CURRENT. CHECK TABLE OK on 94 tables in each of nsubebdev and nsubebtest.
- Grading systems, one per education level, used at once: migration 2026_12_26_000001, backup `restore5b19988d969b.sql`.
- Result formats by level, 1 to 16 CAs plus the exam: migration 2026_12_27_000001, backup `restore5b6a4f4982ee.sql`. Full suite after it: 116 tests, 3041 assertions, OK (storage/formats-full.txt).
- Comment results as a choice, formats per session, moderation, affective and psychomotor skills, modals: migration 2026_12_28_000001, backup `restore5b28e081afeb.sql`. Migration 2026_12_28_000002 (word grades removed), backup `restore5b1ccdd0191d.sql`. Both ran on nsubebdev and nsubebtest. All backups are in storage/app/private with 94 verified checksums.
- On nsubebdev the standard grading system now covers ECCE too, and the ECCE format was replaced by comment results. nsubebdev held no result sheets at the time.
- Sample report cards were rendered to PDF and looked at. No page was checked in a browser.
- Formats per session with the archive on /standards/formats, and old sessions locked against every later change: migration 2026_12_28_000003 on both databases, backup `restore5b04ee5ecaf0.sql`. ResultFormatTest, GradingTest and ResultsTest: 13 tests, 445 assertions, OK (storage/comments2.txt).
- Full suite after that: 119 tests, 1 failure (storage/comments-full.txt). The board's name remembered by `Branding` in an earlier test of the same run reached the old-session test. Fixed: the base test case forgets it, and the built-in fallback name no longer prints "Nasarawa State State".
- /standards/behaviour redesigned (`App\Behaviour`): skills, ratings and bank comments added one or many at a time, edited in modals, used at once; ready comments on /results. No migration. Breadcrumbs no longer print "&amp;".
- Full suite after all of this: 122 tests, 3271 assertions, OK (storage/behaviour-full.txt).
- Checked in headless Edge on a saved copy of the dev page: light, dark and phone layouts, the modals, add/remove rows, select all. Signed-in saving in a browser, and the ready comment list on /results, were not checked in a browser; the tests cover both on the server side.

### C16: bulk learner admission and AI settings (19 December 2026)
- Migration 2026_12_29_000001 on both databases, backup `storage/app/private/restore5b71bf33aff6.sql` (95 checksums). db:seed and demo-seed run on nsubebdev.
- /learners/bulk (table, Excel, AI photo) and /configuration/ai. Teachers are refused. Old learner workbooks closed by default.
- Checked in headless Edge on saved copies of the dev pages: layouts, paste, rows, Enter, class lock, what the form sends. The writing sheet was rendered and looked at.
- Not checked: a real AI service (no key), real handwriting, signed-in saving in a browser.
- First full run stopped with a fatal error: the 150 second limit of the photo step applied to the whole test run. Fixed: the limit is set for web requests only. Religions cut to Islam and Christianity (owner).
- Full suite after that: 128 tests, 3455 assertions, OK (storage/admission-full.txt).
- Afterwards the PDF writing sheet was extended from 40 to 200 learners (the Excel limit) and the scan to 10 photos at a time; BulkAdmissionTest rerun, OK. The full suite was not repeated for this.

### C17: arms registered by the school (19 December 2026)
- Migration 2026_12_30_000001_school_arms on both databases, backup `storage/app/private/restore5b4b73ddcb3b.sql` (96 checksums). Existing classes became registered arms. db:seed and demo-seed run on nsubebdev: new right `arms.manage`, four sample school EMIS officers (cpk.emis, lep.emis, khp.emis, gjk.emis).
- /class-arms (`App\ClassArms`). Admission lists a class's registered arms and requires one; a class without arms has no arm box. Typed arms are gone.
- Found and fixed on the way: an EMIS officer posted to a school got no menu.
- Full suite after that: 131 tests, 3532 assertions, OK (storage/arms-full.txt).
- Checked in headless Edge on saved copies of the dev pages: arms page, Add arms window, HQ view, and the arm list appearing, disappearing and locking Excel. Signed-in saving in a browser was not checked; the tests cover it on the server side.

### C18: learner IDs made by the portal; HQ and LGEA offices register arms directly (19 December 2026)
- Owner decision: HQ and LGEA offices add arms and admit learners directly, without impersonation. `arms.manage` now also belongs to lgea-administrator.
- Learner IDs STU/2026/CPN/00001 (`App\LearnerNumber`, table `school_numbers`). Migration 2026_12_30_000002 on both databases, backup `storage/app/private/restore5bcde2f412e6.sql` (97 checksums). The 165 sample learners keep their old sample numbers.
- LearnerNumberTest, ClassArmsTest, BulkAdmissionTest, RegistryTest, PhaseBTest and PhaseCTest OK after two corrections. Full suite, run again after the database recovery below: 133 tests, 3561 assertions, OK (storage/learner-ids-full.txt).
- The computer was switched off during the full suite of C18. The database then refused to start ("Aria recovery failed": MariaDB's own system tables; the project tables recovered normally). The first repair attempt also moved `aria_log_control` and lost the 11 rows of mysql.db in the working folder. The repair was then rehearsed on a copy of the untouched folder and that copy put in place. Afterwards CHECK TABLE: 98 of 98 OK in nsubebdev and nsubebtest, 28 of 28 in mysql; mysql.db 11 rows. Kept: `storage/phase5-db-before-repair-20261219` (untouched) and `storage/phase5-db-failed-repair-20261219`.

### C19: learner user IDs and passwords (19 December 2026)
- Owner decisions: user ID STU/2026/LAF-LEP/00001 (year admitted, local government, the school's own automatic code, the school's own count), never changes; the portal makes the password; the admission number is separate, optional and entered by the school; headquarters changes passwords and may let schools do so. Replaces the ID form of C18.
- `App\LearnerLogin`, /learners/logins, login cards (PDF), sign-in with user ID or email. Migration 2026_12_30_000003 on both databases, backup `storage/app/private/restore5b1775aa83b5.sql` (98 checksums).
- nsubebdev: all 166 learners at open schools (165 sample, 1 entered by the owner) have a new ID and password; a second seed run changed nothing.
- Checked on the running dev portal by real sign-in as learners of two schools: their pages open, staff pages answer 403.
- LearnerLoginTest 3 tests, 113 assertions, OK. Full suite: 136 tests, 3686 assertions, OK (storage/learner-logins-full.txt). Only the small print on the login card was shortened after it; LearnerLoginTest rerun.

### C20: impersonation without a reason (19 December 2026)
- Owner decision. The reason is gone from both entry forms, the server, the Configuration Centre and the seed. The log keeps who, whom, when and the actions; earlier sessions still show their reason. No migration.
- Full suite: 135 tests, 3673 assertions, OK (storage/impersonation-full.txt).

### C21: promotion and enrolment figures (19 December 2026)
- Owner request: KEMIS-style promotion where every learner is promoted, repeating or dropped out with a reason; next class worked out; double promotion approved by headquarters; enrolment figures by gender, age, orphans, repeaters and dropouts. Owner correction the same day: no minimum or maximum age anywhere, ages only from the date of birth.
- `App\Promotion` (/promotions), `App\Enrolment` (/enrolment, /enrolment/details), `App\Reports\EnrolmentReport`. Migration 2026_12_31_000001 on both databases, backup `storage/app/private/restore5bddf9198b13.sql` (99 checksums). The age range is gone from class levels.
- Sample data: 40 learners of Lafia East in 2025/2026 classes; 30 wait for a decision.
- PromotionTest 4 tests, 140 assertions, OK. Full suite together with C22 below.
- Checked in headless Edge on saved copies of the dev pages. Saving while signed in was not checked in a browser; the tests cover it on the server side.

### C22: enrolment charts, poster and zones (19 December 2026)
- Owner request, after a photograph of a local government's banner: charts of enrolment by area, gender, age, repeaters and dropouts; the state compares local governments and a local government compares its zones; a poster PDF in large printable sizes.
- `App\Reports\EnrolmentCharts` draws the page (/enrolment/charts) and the poster (/enrolment/poster, A4 to A0 and a 1.2 m by 1.7 m banner) from one drawing. `App\Zones` (/zones). Migration 2026_12_31_000002 on both databases, backup `storage/app/private/restore5b12b3d6c1a3.sql` (100 checksums).
- The test database needs `db:seed` after C21, because some tests load only the sample data. Done.
- EnrolmentChartsTest 3 tests, OK. Full suite: 142 tests, 2 failures (storage/charts-full.txt): a test that opens every menu link within a minute met the speed limit, and one expected the old learner count of Lafia. Both tests corrected; see C23 for the next full run.
- Looked at: posters rendered from the PDF (sample data and made-up large numbers), the chart page in light and dark, the zones page. Not checked: paper prints, hover boxes in a browser, signed-in saving in a browser.

### C23: transfers and the learner's record (19 December 2026)
- Owner request: learners move between schools easily and their records, above all report cards, stay readable in the new school and for the learner.
- Before this, released report cards of an earlier school were closed to the learner and to the new school. Now `Results::canSee` opens them to the learner and to the learner's present school, one learner at a time. Parents' details and private images follow too.
- `App\Transfers`: /transfers (one or many learners, the new school takes them in, an office over both schools does both), /learners/{id}/record and /my-record. Policy `transfer_approval` (0 at first) lets headquarters approve first. No migration.
- TransferTest 3 tests, OK. Full suite: see C25.

### C24: enrolment over the sessions (19 December 2026)
- Owner request: this session against the last, and the last 5, 10 or all sessions. `App\Reports\EnrolmentTrend`, /enrolment/trends with charts, tables, exports and a poster in the same sizes. No migration.
- The portal holds two sessions, so longer periods were judged with made-up numbers only.
- Full suite: see C25.

### C25: staff and learners compared (19 December 2026)
- Owner request. `App\Reports\StaffingReport`, /enrolment/staffing with charts, table, exports and a poster: learners per teacher, share of teachers against share of learners, gender of both. No migration.
- Owner, same day: all local governments are compared by local government, one local government by its zones, and schools can be compared too. "Compare by" (local governments, zones, schools) is on every statistics page, its exports and posters. Sample zones for all 13 LGEAs, and a sample EMIS officer of an LGEA (lafia.emis).
- Full suite for C23, C24 and C25 together: 147 tests, 4158 assertions, OK (storage/statistics-full.txt).

### C26: fuller demo data, and ages side by side (19 December 2026)
- Owner requests. `php artisan nsubeb:demo-fill` adds five zones to each local government with a sample primary and junior secondary school in each, staff, and learners of two sessions with promotion decisions. Development only, separate from nsubeb:demo-seed. Codes begin with SMP-.
- The age chart shows male and female columns side by side for each age, on the page and the poster.
- Owner, same day: names under the charts are in capitals, bold and larger; where they do not fit side by side they stand upright, as on a printed banner.
- nsubebdev filled on the owner's request: 130 sample schools, 65 zones, 6,271 learners enrolled now; backup storage/app/private/restore5b05e5d6feab.sql (101 checksums). Full suite before C26: 147 tests, OK. After C26 the affected tests only: EnrolmentChartsTest and DemoFillTest, 6 tests, 226 assertions, OK.
- Owner, same day: the name of the local government (or zone, school, state) is the largest text of each poster, in bold capitals on white, and stands large on the chart pages. EnrolmentChartsTest OK after it; the full suite was not repeated.

### C27: 2025/2026 current again, for the owner's promotion test (19 December 2026)
- Owner request: 2025/2026 is the active session and 2026/2027 looks as if it was just added, so that the owner can promote learners into it.
- Data change on nsubebdev only, by a one-off script, after backup storage/app/private/restore5b2bfe97b398.sql (101 checksums). All 5,988 sample decisions were taken back. The 1,342 learners placed straight into 2026/2027 are now in the same class of 2025/2026. 2025/2026 and its Third Term are open and current, its first two terms closed, 2026/2027 and its terms planned. Result: 7,360 learners in 722 classes of 2025/2026, 149 without a class, no class and no learner in 2026/2027.
- Promotion before the next session is made current: promoted learners still count in the current session; the next session shows how many wait for a decision; a dropout counts in the session that is still current; a junior school takes Primary 6 finishers into the session they finished for; a promoted learner cannot be transferred until that session is current.
- Dropout reasons are only chosen from the list. The text box is gone and typed text is ignored. Migration 2026_12_31_000003 replaces "Other" with "Not known" in the list.
- PromotionTest, EnrolmentChartsTest and TransferTest: 15 tests, 511 assertions, OK. A trial on nsubebdev, rolled back: 40 learners of Lafia East Pilot decided, the school's figures unchanged. Full suite: see C28.

### C28: a reason for each learner, and lists SUBEB keeps (19 December 2026)
- Owner requests. When several learners are ticked, each has a line with a searchable list for the reason, for dropping out (needed) and for repeating (optional). "Same reason for most of them" fills in all lines; each can still be changed. Nothing is typed.
- `App\PromotionReasons`, /promotion-reasons (right `references.manage` at headquarters): add, rename, remove and bring back the reasons of both lists. A removed reason stays on the records that have it.
- New catalog type `repeat_reason` with eight starting reasons, migration 2026_12_31_000004, backup storage/app/private/restore5bc4149eb9b9.sql (101 checksums). New table "Why learners are repeating" on /enrolment with its exports.
- Both windows and the reasons page looked at in headless Edge with the real pages of nsubebdev; searching, filling in all and changing one were clicked by a script.
- Full suite for C27 and C28: see C29.

### C29: graduation and certificates that can be checked (19 December 2026)
- Owner request: mark Primary 6 and JSS 3 learners as graduated, let Primary 6 move on to JSS 1, and give a good-looking certificate with a barcode that the public can check. The owner then asked for A4 portrait.
- Backup `storage/app/private/restore5bc9b458cc3b.sql` (101 table checksums) before migration `2026_12_31_000005_certificates` (tables `certificates` and `certificate_checks`), run on nsubebdev and nsubebtest.
- `App\Certificates` (issue, replace, cancel, /graduates, /certificate-design, public /verify), `App\CertificateArt` (the drawing, 840 by 1188, same for page and PDF), `App\Barcode` (Code 128). Graduating on /promotions issues the certificate; undoing the decision withdraws it.
- Trial on nsubebdev, rolled back: 10 Primary 6 learners of Lafia East Pilot graduated, 10 certificates, one PDF of 10 A4 portrait pages, 0.5 MB, in 3 to 5 seconds.
- Looked at in browser pictures: the portrait certificate in green and navy (long name, Hausa letters), the certificate page, Graduates, Certificate design, the check page and the Primary 6 promotion page.
- Not checked: the PDF file by eye, a real barcode or QR reader, a print on paper. The test decodes the barcode.
- Full suite (storage/certificates-full.txt, 26 min): 155 tests, 4361 assertions, 1 failure. ShellTest got 429 on /impersonation, because the pages limited to 30 a minute shared one counter with all other pages. Those two route groups now have their own counters (`access` in routes/web.php, `strict` in routes/operations.php). ShellTest, CertificateTest and PromotionTest were then run again: 18 tests, 872 assertions, OK. The full suite was not repeated after this fix.

### C30: staff onboarding (20 December 2026)
- Owner request: add many staff at once as for learners (first, middle and surname, gender, religion, date of birth), make their user IDs and passwords, let them fill in the rest themselves, and transfer them between schools.
- Backup before the migration: storage/app/private/restore5be9e9f17d1d.sql, 103 checksums verified.
- Migration `2027_01_01_000001_staff_records` (tables `staff_numbers`, `staff_logins`, `staff_details`, `staff_choices`; `appointments.designation` and `appointed` may now be empty), run on nsubebtest and nsubebdev.
- Code: `App\BulkStaff` (/staff/bulk), `App\StaffNumber`, `App\StaffLogin` (/staff/logins and cards), `App\StaffRecord` (/my-profile, /staff/{id}), `App\StaffTransfers` (/staff/transfers), `App\StaffLists` (/staff-lists), `App\ChoiceLists` (shared with the promotion reasons), command `nsubeb:staff-logins {--sample}`.
- `nsubeb:demo-passwords` now leaves out learners by their record, not by their user ID, because the sample heads and teachers have a user ID as well.
- nsubebdev: 762 existing staff got logins, 606 sample records were filled in with made-up details, and all 826 posted staff have a completeness figure. Sessions unchanged.
- Related tests: staff and neighbouring suites (storage/staff-related.txt): 59 tests, 1 failure in LearnerLoginTest, which assumed only learners have user IDs; the test was corrected and passed in the full suite.
- Looked at in browser pictures: bulk page, My record (personal also at 500 px wide, qualifications, work), the office view of employment, directory, logins, transfers, staff lists, dashboard prompt. The PDF list and login cards were made but not looked at.
- Not checked: a real photo of a paper list with a real AI service, the printed sheets and cards on paper, a real phone.
- Full suite: storage/staff-full.txt, 16 min: 168 tests, 4791 assertions, 1 failure. The failing check in StaffOnboardingTest opened /access with an account that may not see it; the test was corrected and StaffOnboardingTest then passed alone (13 tests, 245 assertions). The full suite was not run again.

### C31: marks entry and central e-learning (20 December 2026)
- Owner prompt docs/PROMPT_MARKS_ELEARNING.md. Report: docs/PHASE_MARKS_ELEARNING_REPORT.md. State before: docs/CURRENT_STATE_MARKS_ELEARNING.md.
- Backups: `storage/app/private/restore5be4469aa599.sql` before migration `2027_01_02_000001_marks`; `storage/app/private/restore5b8bb2e96d7a.sql` (110 checksums verified) before `2027_01_03_000001_elearning`. Both migrations are on nsubebtest and nsubebdev, followed by `db:seed --force` and `nsubeb:demo-seed` on nsubebdev.
- First full suite (storage/logs/suite-marks-elearning.txt, 24 min): 205 tests, 5194 assertions, 6 failures. Four tests expected the older form, role count or menu. One check in LearnerLoginTest showed a real fault: a learner without a class was refused on the tests page, and now sees a message. Another real fault was seen in the output: the "Enter marks" link on /results lost the subject. Both were corrected.
- A second run was stopped on purpose when the Primary 1 samples were added. Final full suite (storage/logs/suite-marks-elearning-3.txt, 29 min): 206 tests, 5671 assertions, OK.
- Looked at in headless Edge on nsubebdev with sample accounts: 40 pages on desktop, 13 on a phone size, 8 in dark mode, one print view; a whole test taken by script, with the line dropped and back. Corrected after looking: hidden fields that were still shown, words broken inside tables, the activity calendar, faint text, lesson editor buttons.
- The check's own attempt and trial import were removed from nsubebdev. So were the first sample practice tests, which were then made again with questions from both weeks.
- Added at the owner's request: Primary 1 questions, lessons and practice, and `nsubeb:demo-learner`, run on nsubebdev for James Okafor (STU/2026/AKW-API/00011) after backup `storage/app/private/restore5bfadfc50cc3.sql` (123 checksums verified). Shehu Zakari was given the class and Saratu Obande the head-teacher role. LearningSeedTest takes a learner through practice list, examination, transfer, approval, release and report sheet. The report sheet on screen was corrected (tables now fill the width; fits a phone).
- Not checked: a real AI service, real Bunny Stream, paper mark sheets, a real phone, a screen reader, load.

### C32: e-library and school courses made user friendly (20 December 2026)
- Owner asked for a careful check that e-learning and e-library are standard and easy to use. Found: the e-library had no books, a bare form and table, refused hq.admin (403, because a role at a retired office stopped the whole page), and an officer had to approve a draft without being able to open it. The school course pages were bare and asked teachers to type a test number.
- Done: new pages in resources/views/library (shelf with covers, categories, search, "Read again", book page, management, add and change a draft); `ELibrary::reachable` ignores retired offices; library officers can open drafts, which is not counted as reading; only the person who added a draft can change it. School course pages redone, with a list of tests instead of a number. My Learning shows books for the learner's class. Menu: teachers have "E-library", and "E-learning" is now "School courses". Phone layout of lessons, the activity calendar and lists corrected.
- No migration. Backup before the samples: `storage/app/private/restore5b2cee71a793.sql`, 123 checksums verified.
- Looked at in headless Edge on nsubebdev: learner, teacher and headquarters pages on desktop and phone, the library also in dark mode. Not checked: audio and video items (there are no sample files), a real phone, a screen reader.
- Full suite (storage/logs/suite-library.txt): 207 tests, 5,706 assertions, OK (17:05), run on 20 December 2026.

### C33: customer service chat (20 December 2026)
- Owner request: a customer service chat like WhatsApp with text, pictures and voice notes, delivered at once, for guests and signed-in visitors, and a login for KEMIS, who is in charge of customer service. "KEMIS login" was read as support team accounts inside this portal. The separate KEMIS system and its database were not touched.
- Done: a chat button on the public website, the sign-in page and every portal page, and a full page at /chat. The KEMIS team signs in at /kemis and works at /support: waiting, own, open and finished chats, search, take over, give to a colleague, finish, ready answers, who is writing. The team lead also has the report, the team's accounts and the settings. Ticks for sent, delivered and read; typing; stars after a finished chat; clearing a guest's chat on a shared computer.
- Delivery: the page asks for news every half second while people talk, and more slowly when it is quiet. This works on any web host. A permanent connection (WebSockets) needs its own server process and was left for later.
- Backup before the migration: `storage/app/private/restore5bab918cce17.sql`, 123 checksums verified. Migration `2027_01_04_000001_support` is on nsubebtest and nsubebdev, followed by `db:seed --force` and `nsubeb:demo-seed` on nsubebdev.
- Measured in headless Edge on nsubebdev, guest and agent in two separate browsers on this computer: text 0.3 to 1.0 s, typing 0.7 s, picture 2.3 s, voice note 2.2 s, new chat at the desk 0.9 s. Before the PHP cache was switched on for port 8013, text took 1.0 to 2.4 s.
- Checked the same way: both directions of text, picture and voice note (made by the browser's test microphone, sent and played), ticks, badge on another page, finish and stars, a message written without a network and sent again (arrived once). Looked at on desktop and phone size, light and dark. The chats made by these checks were removed.
- SupportTest: 5 tests, 140 assertions, OK.
- Not checked: a real phone or microphone, Safari and iPhone, a screen reader, many chats at once.
- Open: how long chats are kept. Nothing is deleted today.
- Full suite (storage/logs/suite-support.txt): OK (212 tests, 5854 assertions), Time: 17:33, 20 December 2026.

### C34: the assistant of the customer service chat, and sign out asks first (20 December 2026)
- Owner request: AI answers some of the questions first, and people can contact a human when they need more help. Also: a window that asks before signing out.
- Done: `App\SupportBot`. The assistant answers only from the answers at /support/answers (26 first answers in resources/support/answers.txt, written from what the portal does; NSUBEB must read them before going live). "Talk to a person" is always there. A person also comes when the visitor asks in words, sends a picture or voice note, gets no answer twice, or when no answer comes within 45 seconds. The team sees these chats under Assistant and can step in. Questions it could not answer are listed with "Write an answer". The report counts what the assistant dealt with.
- AI service: optional. It needs a key and the permission `ai_support_chat` (off by default; since C35 both are for KEMIS). It words replies from the written answers only. A reply without a source, or with a number or link that stands in no written answer, is thrown away. Email addresses, links, user IDs and long numbers are taken out first; a name typed inside a sentence is not recognised. What learners write is never sent. If the service fails, the written answers go on.
- Backup before the migration: `storage/app/private/restore5ba8f614d2a1.sql`, 127 checksums verified. Migration `2027_01_05_000001_support_assistant` is on nsubebtest and nsubebdev, followed by `db:seed --force`.
- Finding the right answer, with 45 trial questions (32 it should answer, 13 it should not): 43 right at first, 45 after two corrections. The corrections were made with the same questions, so real use will be lower.
- Looked at in headless Edge: guest on phone size, desktop website, desk, teaching page, sign-out window (No stays, Yes signs out). SupportBotTest: 5 tests, 91 assertions, OK.
- Not checked: a real AI service (no key is saved; the tests use a pretend one).
- The full suite of this step was stopped at about 80 percent, without a failure so far, because C35 changed the same code.

### C35: KEMIS decides about AI, keys only in .env (20 December 2026)
- Owner decision: the use of AI and the model are for KEMIS, not head office; keys go in .env.
- Done: the right `ai.manage` moved from SUBEB Administrator to KEMIS customer service lead (the platform administrator keeps it). /configuration/ai is now in the KEMIS menu and also holds what AI may be used for. The key field is gone; keys are read only from .env (`AI_API_KEY` with `AI_PROVIDER`, or `AI_KEY_GROQ`, `AI_KEY_GEMINI`, `AI_KEY_OPENAI`). The old key columns in `ai_providers` are emptied and no longer read. phpunit.xml keeps real keys out of the tests.
- Backup before the migration: `storage/app/private/restore5b1733905f37.sql`, 129 checksums verified. Migration `2027_01_06_000001_ai_to_kemis` is on nsubebtest and nsubebdev.
- Tried with the real Groq service and the owner's key, made-up questions only: the test picture was read (14.7 s); 10 questions in English, Pidgin and Hausa, answers mostly in 1 to 3 s, two took 6 and 14 s. An invented fee and a request for a password were not answered. The first Hausa reply was nonsense, so the assistant now understands Hausa and always replies in English.
- On nsubebdev the assistant may use the AI service (`ai_support_chat` = 1). Reading mark sheets is off.
- Full suite (storage/logs/suite-ai-kemis.txt): OK (218 tests, 5966 assertions), 20 December 2026.

### C36: management staff by department, and the public website (20 December 2026)
- **Management staff.** Staff of SUBEB headquarters and of each LGEA, by department, with the same record as school staff: /office-staff, /office-staff/bulk, /office-staff/departments. Migration 2027_01_07_000001 ran on nsubebtest and nsubebdev. Backup `restore5b8267d69f33.sql` verified before it. 150 sample officers on dev.
- **Website.** New public site (public/site/site.css, views in resources/views/site) and new editor /admin/website. Migration 2027_01_08_000001 (order of entries, website rights for KEMIS and SUBEB) ran on both databases.
- **Content.** `php artisan nsubeb:website-content` loads resources/website/content.php and departments.php: chairman, 4 Board members, 10 directors, 11 departments with full texts, history, mandate, figures, contact, pictures. It never changes an entry that exists, except that a published department without any text gets its first one.
- **Backups, as they happened.** The first load (37 entries) and the migration 2027_01_08 ran without a fresh backup; `restore5b72e6a3b2ce.sql` was verified right after them. The 12 pictures were loaded after a backup whose check had failed. The department texts were loaded after `restore5b0a5ac0b3d9.sql` verified (129 checksums). The 55 promotions were unchanged when last counted, before the pictures.
- **Backup check.** `support_chats` failed the comparison whenever somebody had the site open, because "last seen" is written every few seconds. tools/phase5b-db.php now leaves visitor_seen, visitor_typing and agent_typing of that one table out of the comparison.
- **Tests.** WebsiteTest, OfficeStaffTest and the menu test: OK (16 tests, 819 assertions). The full suite of this step was stopped at 159 of 226 tests, without a failure so far, so that C37 could be installed. The full suite of C39 covers it.
- **Browser.** 1920, 1366, 1261, 1181, 1024, 768, 390 and 320 pixels: no page wider than the screen. Editing, photo upload and publishing done as KEMIS; editor pages opened as SUBEB administrator, also dark and on a phone.
- **Not possible here.** No picture generator is available in this session. The pictures are the set made earlier with the first design, until now mostly unused. X and TikTok show posts only after signing in, so no picture was taken from there.

### C37: lesson notes shared by teachers (20 December 2026)
- Owner request: teachers share lesson notes with the state, and the note with the best ratings and use becomes the official one.
- Done: /shared-notes. The writer shares an approved note, the school recommends it, SUBEB publishes it: three different people. Teachers rate it once (1 to 5 stars) and start their own draft from it. Score = stars (70) + use (30), only from other schools. A note needs 3 ratings and 2 uses, and must lead by 5 points to replace the official one. All five numbers are policies; with `shared_note_auto` = 0 SUBEB chooses. SUBEB can remove a note with a reason, and the next best follows.
- Migration `2027_01_09_000001_shared_notes`. Samples: 5 notes (`App\Seeding\NoteSeed`).
- SharedNotesTest: 6 tests.

### C38: the installable app and use without internet (20 December 2026)
- Owner request: a progressive web app; practice tests, e-library books, marks entry and most other functions without internet; videos only online.
- Done: the portal can be installed (name, colour and logo from the branding). A person switches "Use without internet" on for a device (/offline). It keeps practice tests, lessons of the term, books an officer allows, marks lists, registers, lesson notes and the pages opened before. Work done without internet is sent when the app is open and connected, once only (`offline_receipts`).
- Kept rules: practice questions are kept without answers and are marked by the portal later. Assessed tests and videos need internet. A mark that somebody changed meanwhile is not overwritten; the teacher is told. Signing out, another person signing in, or `offline_days` (14) without a connection removes the pages and books. Work not sent yet stays on the device for its owner.
- Migration `2027_01_10_000001_offline`. pdf.js 4.10.38 (Apache licence) is kept in public/vendor/pdfjs.
- Faults found on the way: registers of learners could not be saved from a browser at all ("Class belongs to another school"), because the school number in a form is text; corrected, and the test now sends text as a form does. A register kept on a day without school had no form; corrected. Pictures of practice questions now open for learners who may take the practice, before they start it.
- Checked in headless Edge on nsubebdev with the connection really cut (a relay in front of the portal was closed): learner (pages, practice, going on after a reload, hand in, marked after reconnecting, a PDF book, sign-out without a connection), teacher (marks, register, lesson pages), a second person on the same device. The checks left one practice attempt of cpk.learner1 and one register of Primary 4A (15 July 2026, all present) on nsubebdev. The mark typed was taken back.
- Not checked: a real phone, iPhone and Safari, installing on a device, a slow connection. Pictures and formulas of all four practice tests were checked again without a connection after the correction: none missing.
- **The app needs a secure address (https)** to install or keep anything. Only this computer (127.0.0.1) is excepted.

### C39: political wards instead of zones (20 December 2026)
- Owner request: zones become the political wards of each LGEA, with names from the internet.
- Done: the 147 wards of the state (resources/wards.php), at /wards; /zones leads there. Source: INEC, Directory of Polling Units, Nasarawa State, revised January 2015, read from the Internet Archive because the address at INEC no longer gives the file. The number of wards agrees with INEC's own table for each of the 13 local governments. Spelling is INEC's; two short forms were written out (Gwanje Gwanje, Angwan Rimi).
- The table `zones`, the right `zones.manage` and the filter `zone` keep their names, so links and history still work.
- Migration `2027_01_11_000001_political_wards` renamed the sample zones and added the rest. The demo seed then placed the sample schools, one in a ward as far as they go, and gave the filled-in schools (SMP-) the name of their ward. **The ward of the named pilot schools is made up too; the LGEAs must set it.**
- Backups: before C37 and C38 `storage/app/private/restore5b6945aeaf7c.sql` (129 checksums verified); before C39 and the seed `storage/app/private/restore5bf6ff7eff20.sql` (133 checksums verified). The 55 promotions were unchanged after it.
- The full suite of this step was stopped at 68 of 239 tests, without a failure so far, because C40 changed the website. The full suite of C40 covers C36 to C40.

### C40: website banner text and Install app button (20 December 2026)
- Owner request: no figures under the banner, a good text instead; a button "Install app", and no questions from the browser when the website opens.
- Done: the text under the banner is the text of the entry "Homepage banner" (/admin/website). The figures stay stored and are hidden on the home page (`Publishing::order`); an editor can give them a place again under Homepage order. "Install app" is in the banner and at the foot of every page (public/site/install.js). Where the browser offers installing, the button opens the browser's own window; elsewhere it shows the steps.
- The website itself asked for nothing on opening. The one request we had added, to keep storage when offline use is switched on, was removed. A Permissions-Policy header now refuses camera, location, USB, serial, HID, Bluetooth and MIDI; the microphone stays for voice notes.
- Backup before the text was loaded: `storage/app/private/restore5b9cf70b2c1c.sql`, 133 checksums verified. `nsubeb:website-content` filled in 1 text and added no entry.
- Checked in headless Edge at 1440, 768 and 390 pixels: nothing opens by itself, the button, its window, and a pretended browser offer. Not checked: really installing on a device.
- Later the same day the owner found the banner and the passage too big. The passage is now one slim strip (first heading, a short text cut at 2 lines, 3 on a phone, and Read more to /about); the banner is shorter and its words are cut. Looked at on 1440, 768 and 390 px; nothing runs over the side at 340 px. These files changed while the full suite was running, before it reached the website tests.
- Full suite of C36 to C40 (20 December 2026): 239 tests, 6572 assertions, no failure, 53 minutes.

### C41: Board email addresses, messages to staff, the two named officers (20 and 21 December 2026)
- Owner request: remove the other SUBEB staff; logins for Muhammed Yusuf Ozegya (Acting Director, Planning, Research and Statistics) and Dr. Kassim Muhammad Kassim (Executive Chairman); a Board address like first.surname@nsubeb.com for every member of staff, never the same twice; typed messages with the logo, written in Summernote with pictures, to all staff, a group or one or several people; sent through Brevo; password recovery through the Board address or the person's own email. The portal will be hosted at InterServer.
- Done: migration `2027_01_12_000001_staff_mail` (staff_emails, mails, mail_receipts, mail_sends, mail_images, mail_settings). `App\StaffEmail` makes and keeps the addresses (a Board address is never given again, even after a person leaves). `App\Mailer` frames every email (logo, colours, address of the Board, rights line), cleans the text and sends through the Brevo API. `App\StaffMail`: /mail, /mail/write, /mail/{id}, /mail/settings, the staff inbox /messages. `nsubeb:mail-send` sends what waits (cron every minute) and `--addresses` gives addresses to staff without one. Summernote 0.9.1 and jQuery 3.7.1 are kept in public/vendor (MIT licences).
- Sign-in with the user ID, the Board address or the person's own email. /forgot takes any of these; the link goes to every working address of the person. Rights: `mail.send` (also the SUBEB management officer), `mail.manage`.
- Until "The mailboxes of these addresses work" is ticked at /mail/settings, nothing is sent to a Board address; sample staff never get mail at one, and .invalid/.test/.example addresses are never mailed.
- Dev data: backup `storage/app/private/restore5b9a923826c0.sql` (133 checksums verified) before the migration; backup `storage/app/private/restore5b3af1671b51.sql` (139 checksums verified) before the data changes. The 33 sample staff of headquarters were retired as nsubeb:sample-purge does (postings ended, people archived, logins switched off, roles revoked; nothing deleted). The two officers were added through `Education::register` at headquarters, in their departments and designations, gender male (owner's answer), date of birth 01/01/1970 as a placeholder (owner's choice, `extra.birth_to_check`), role SUBEB management officer. Their passwords are made by the portal and are not written anywhere: headquarters sees and prints them at /staff/logins (Nasarawa SUBEB). Addresses: muhammad.kassim@nsubeb.com (first name equals surname, so the middle name is used) and muhammed.ozegya@nsubeb.com. 945 other staff got their address; no address twice. The 64 staff without a login are at the 10 closed sample schools. The 55 promotions are unchanged. The test draft was removed.
- Tests: StaffMailTest 4 tests; with StaffOnboarding, OfficeStaff, Foundation, Registry, LearnerLogin, Shell, PhaseB, PhaseC and Website: 79 tests, all OK.
- Checked in headless Edge: writing, a picture, templates, preview on computer and phone, choosing people, the review page with the "not filled in yet" warning, settings, phone width, /forgot signed out.
- Not checked: real sending (no Brevo key yet), how Gmail and Outlook show the email, real Board mailboxes.

### C42 to C44: bell, Powered by KEMIS, photos, service history, our own windows (21 December 2026)
- Owner requests: notifications in a bell at the top, not on the dashboard; "Powered by KEMIS" with a link to www.kemisng.com on the website, the portal and everything printed, charts included; no "demonstration" or "AI illustrations" notes on the website; the website photos of the Executive Chairman and the Acting Director as their passport photos; staff update their service history; no window of the browser anywhere (alert, confirm, prompt, "Leave site?", form bubbles).
- Done: `App\Notices` feeds the bell (messages, documents, own email, staff record, sample note). `Branding::POWERED`, `POWERED_URL`, `PRINTED`; `Branding::stamp` puts "Powered by KEMIS · www.kemisng.com" at the foot of every page of every PDF; `Branding::sheets` in the print footer of report workbooks; the enrolment poster carries it too. Emails end with the link. `public/ask.js`: `Ask`, `AskText`, `Tell`, `Unsaved` and the form checks in the page. Migration `2027_01_13_000001_service_history`: earlier places told by the person, confirmed by the office (`/staff-service`); postings are unchanged, so access and the figures of a session do not move.
- Dev: backup `storage/app/private/restore5baa06d21a69.sql` (139 checksums verified) before the photos, `storage/app/private/restore5b025167646c.sql` (139 checksums verified) before the migration. Photos taken from the published website entries, only re-encoded.
- Left as it is: closing the tab with unsaved work is not asked (only the browser could ask); the browser's own install confirmation and microphone permission stay; the "SAMPLE DATA" mark on charts and certificates made from sample records stays.
- Checked in headless Edge: bell on computer and phone, service history add and the checks under the fields, our "Leave without saving?" window, website footer on computer and phone, the photo.

### C45 and C46: service history in a window; every PDF a download (21 December 2026)
- Owner requests: change entries of the service history too, adding and changing in a window on the same page; every PDF downloaded, never opened in the browser, after a question in our own window.
- Done: `StaffRecord::service` takes `edit`; a change by the person makes the entry wait for the office again, a change by the office counts at once. The window is `#sv-dialog` (public/staff.js). On a phone the history shows as cards.
- PDFs: identity cards, mark sheets, operation reports and report cards are now sent as `attachment` (the others already were). A PDF kept in `App\PrivateFiles` or sent in a chat is always a download; pictures still show in the page. public/ask.js asks "Download this PDF?" before every PDF link or button (export=pdf, format=pdf, a `data-pdf` mark, or the PDF paths listed there) and then downloads without leaving the page. Excel is not asked.
- Left as it is: the licensed books of the e-library (/elibrary/…/read) are read in the page and are never downloaded, by their licence.
- Checked in headless Edge: the window to add and to change, on computer and phone; "Download this PDF?" on login cards and on a report export, the file requested once and the page kept; Excel without a question.

### C50: the NSUBEB school register replaces the earlier list (21 December 2026)
- Owner request: load data(8).xlsx (state, LGA, ward, "PRY|JSS name (code)"), drop the "na " before values, a new entry per school code, schools with an unknown ward too; retire or delete every other school; little or no demo data before go-live. Owner accepted going ahead without a verified backup.
- Done: `nsubeb:school-register <file> [--retire-others] [--dry-run]` (app/Console/Commands/SchoolRegister.php). Code = the register's school code; PRY gives primary with ECCDE (ECCDE only for child care centres, special for deaf/special), JSS gives junior secondary. Ward spellings of the register are mapped to the portal wards in resources/school-register-wards.php; "Unknown" (202) and "Gidan Ausa (Musha)" (2) start without a ward.
- Dev: 1,808 schools added (1,402 primary with ECCDE, 362 JSS, 37 ECCDE, 7 special; 1,604 with a ward). Retired: 1,377 schools of the earlier list closed, 95,121 people archived (every sample learner and staff, and the sample office staff), 117 Board addresses released, 84,435 logins switched off. Active people now: the two officers. Demonstration office accounts (hq.admin, hq.emis, hq.officer2, lafia/keffi/karu.admin, lafia.emis, kemis.*) still sign in. Nothing deleted.
- Database incident: after two forced stops the dedicated server would not start (mysql.db index corrupt; mended with aria_chk from the offline copy's index file and REPAIR TABLE; mysql.time_zone repaired). Backups then failed: the server crashed (btr0pcur.cc line 527) reading the check copy of audit_events; a direct copy of that table checksums equal, and all 140 nsubebdev tables pass mysqlcheck. tools/phase5-database.ps1 now starts with the change buffer and adaptive hash index off. The verified backup still fails; the latest unverified dump is storage/app/private/restore5bfb25ccecfe.sql (with .sha256). Recommended next: rebuild the data folder from a fresh dump (owner approval).
- Not done yet: sample practice questions (resources/samples/practice, 432 questions, app/Seeding/PracticeSeed.php, nsubeb:demo-practice): written and parsed, never run; PracticeSeed::school() still looks for NSB-LAF- codes and needs sample writers, which conflicts with "no demo data". One login per role: waits for the owner (demo accounts get passwords only from nsubeb:demo-passwords).
- Tests: SchoolRegisterTest (2 tests, 36 assertions) OK.
- Go-live work the same night (owner: "go ahead with whatever will make this look great and ready to go live"):
  - Database rebuilt. Root cause found: with native async I/O off (simulated I/O, set on 19 December), MariaDB 10.4.32 on this machine lost page writes of large tables (pages read back empty). Dumps of nsubebdev, nsubebtest and the accounts were taken, every table checksummed, the old data folder kept offline as storage/phase5-db-before-rebuild, a fresh folder made with mysql_install_db, the dumps loaded with native I/O on, and all 280 checksums compared equal. tools/phase5-database.ps1 now keeps native I/O on. `php tools/phase5b-db.php backup` verifies again (storage/app/private/restore5bf7deb17791.sql, 140 checksums).
  - /compare ran over 60 seconds with the real schools (one million queries in register completeness). Attendance::summary skips a school with no class and no register, reads each school's name and each session once; Scope::resolver reads the weekday rule once per span. /compare at state level: 4.3 s. AttendanceTest, CompareTest, IntelligenceTest pass.
  - Error pages: Laravel's own 401/402/403/404/419/429/500/503 pages (inline styles, against the CSP) were shown instead of ours; resources/views/errors now has each code.
  - Names: 119 school names tidied (LGEA, RCM, CMS, SUM, IDP in capitals; "for the", "and" in small letters; "Takalafiya II"; "Nursery/Primary"), each with a rename in unit_history. The loader does this on import and on a second run.
  - Full suite after all of this: 249 tests, 6,828 assertions, all OK (23 min 40 s).
  - Browser walk through every menu page as hq.admin and /wards as lafia.emis in headless Edge: no server error after the fixes; 403 only where the account has no right.

### C47 and C48: every download asked first; the real list of schools; wards in groups (21 December 2026)
- Owner requests: Excel and every other file asked first like PDFs ("they might have clicked by mistake"); load NSUBEB's list of public primary schools (1,379 rows) without the demo schools; sample learners in the real schools; wards for the schools, from what can be found online; the LGEA EMIS officer ticks a group of schools and chooses their ward.
- Owner decisions (21 December 2026): a name that comes twice in one LGEA is one school (Kantsakuwa, Lafia; Farin Dutse, Nasarawa): 1,377 schools. Names in normal case, typing errors mended (SCHIOOL, PRIAMRY, CNTRE, CENTER, NUSERY). Classes by name: child care and nursery centres ECCDE only, schools for the deaf special education, the rest primary with ECCDE. The sample schools are closed ("why keep the demo").
- Done: public/ask.js asks "Download this Excel file?", "…CSV file?", "…PDF?" or "…file?" before any download (export or format xlsx/csv/pdf, templates, /marks/excel, e-library downloads, `download` links, `data-file`); uploads are never asked. `nsubeb:school-list <file> [--retire-samples] [--dry-run]` (app/Console/Commands/SchoolList.php) loads the list through `Registry::create`, with provisional codes NSB-<LGA>-<nnnn>, school numbers, profile (public, open, extra.list) and levels; again it adds nothing. resources/school-wards.php: a ward suggested for 500 schools from the INEC Directory of Polling Units, Nasarawa, January 2015 (the place in the name is the ward, or a polling unit of exactly one ward); the other 877 had no clear match. /wards: tick schools, "Put them in" a ward, or "Suggested ward is right"; a filter for without a ward, suggested, or one ward; ward names fold away below. `nsubeb:demo-fill --real` puts sample staff and learners (with last session's promotions) in the real schools. Sample staff get no Board address (`StaffEmail::backfill`), and closing a sample school gives the addresses of its staff back. `nsubeb:demo-seed` and new SMP- schools refuse on dev once the list is loaded.
- Dev: backup `storage/app/private/restore5b30ab2ad8f2.sql` (140 checksums verified) before the import. 1,377 schools added, 500 with a suggested ward; 143 sample schools closed with 24,581 people and 8,279 logins (nothing deleted); 764 sample Board addresses given back. HQ and LGEA logins and the two officers unchanged.
- Sample fill: `nsubeb:demo-fill --real` filled all 1,377 schools: 87,393 sample learners and 7,611 sample staff, none with a Board address. After it SchoolListTest, EnrolmentChartsTest and StaffMailTest passed (12 tests, 374 assertions).
- Tests: SchoolListTest (3), and Phase4ATest now looks for the sample note in the bell. Full suite before these changes: 244 tests, 242 passed; the 2 failures (dashboard text; the database out of memory while a browser ran) pass when run again after the fix.

- 21 December 2026, owner decision: the old data folders storage/phase5-db-before-rebuild, phase5-db-before-repair-20261219, phase5-db-copy-20261219 and phase5-db-failed-repair-20261219 were deleted (about 11 GB). The live folder is storage/phase5-db; the latest verified backup is storage/app/private/restore5bf7deb17791.sql.

- 22 December 2026 (C52): the computer was switched off with the database running. Aria recovery failed again (MariaDB system tables only). Repaired with aria_chk --zerofill and REPAIR TABLE with a large aria_sort_buffer_size, one table at a time; mysqlcheck --repair on the whole mysql schema crashed the server and damaged mysql.gtid_slave_pos (restored from the copy in storage/phase5-db-aria-backup-20261222) and emptied mysql.db (11 rows restored from storage/app/private/rebuild50/grants.sql). All 284 table files pass innochecksum; mysqlcheck 308 of 308 OK; verified backup storage/app/private/restore5b3ab512f2b3.sql (140 checksums). Always stop the database before switching the computer off.
- C52 sample logins, at the owner's request: one head teacher, one Primary 4 class teacher and one Primary 4 learner at LGEA Primary School Fadama Bauna North (25080143, Lafia), all tagged sample, staff with no Board address. User IDs STF/2026/LAF-FAM/00001, STF/2026/LAF-FAM/00002, STU/2025/LAF-FAM/00001; passwords are portal-made and shown on the Staff logins and Learner logins pages.

- C52, owner request: one sample login for each remaining role (13 people, tagged sample, no Board address): HQ STF/2026/HQ/00036 to 00041 (SUBEB administrator, EMIS officer, academic standards, examination, content manager, ICT); Lafia LGEA STF/2026/LAF-LGEA/00010 to 00013 (LGEA administrator, EMIS officer, education inspector, monitoring officer); Fadama Bauna North STF/2026/LAF-FAM/00003 to 00005 (school EMIS, store, library). Passwords portal-made, on the Staff logins page.
- Found in C52: a learner in a real school sees no practice tests and no lessons (the sample content is for Primary 1, Primary 4 and JSS 1 only, and the real schools have no class subjects yet). The e-library works.

- C53 (22 December 2026): Cloudinary for every picture through App\Images, Bunny for videos (already built). Migration 2027_01_14_000001_cloud_images on both databases after backup storage/app/private/restore5bfaba67c2be.sql (140 checksums). .env has the empty Bunny, Cloudinary and Brevo lines; phpunit.xml forces them empty. Next: the owner fills the test accounts, php artisan config:clear, php artisan nsubeb:images-to-cloud, then an upload of a photo and a video.

- C53 demo content for Primary 4 at Fadama Bauna North (owner request): class subjects (8, curriculum core); Esther Agyo (content manager, sample) made subject developer for P4 English, Mathematics and Basic Science and Technology; two owner-supplied videos sent to Bunny and published by Grace Ombugu: Mathematics "Learning addition" (week 2 day 1, new item 91) and English "Naming words" (item 17); four lesson plans (original text, PDF) added by the class teacher Peter Adoga through /teach as "From your teacher" notes; 24 P4 Basic Science and Technology questions and two practice tests through PracticeSeed. Verified backup before: storage/app/private/restore5bac6d33ee85.sql (141 checksums).
- Fixed in C53: outgoing requests were allowed only to the AI services (AppServiceProvider), so Bunny, Cloudinary and Brevo calls were refused. Each is now allowed once its keys are in .env; tests still reach none.
- C54 (22 December 2026): Udemy-style course player for learners. /learn/lessons shows My courses (one card per subject and term, with progress and Continue). /learn/course/{subject}/{term} (App\Learn::course) plays videos and lessons week by week in curriculum order (week, day, video first), with a Course content sidebar grouped by week, the teacher's lesson plans (item_supplements) under each item, week and term practice tests, Previous/Next, and an Up next countdown that moves to the next item 5 seconds after a Bunny video ends (public/lesson.js, Bunny::player autoplay). A week may hold several videos and lessons. Subjects outside the learner's class give 404; no answers are shown. Tests: ELearningTest (25 tests) passes. Demo: Zainab Ogah (STU/2025/LAF-FAM/00001), Maths and English Primary 4 term 1.
- C55 (22 December 2026, owner requests): (1) Four more openly licensed videos for Primary 4, published through the normal writer and publisher (Esther Agyo, Grace Ombugu): Mathematics week 2 "Finding the difference" and "Three ways to subtract" (Mrs. Durham, Claymont fourth grade, public domain), English week 1 "Nouns that show owning" (Ashley Moore, public domain) and week 2 "Action verbs" (CC BY 3.0, clip art of unknown source: replace before go-live). Each credits its source in the item text. All are from the Internet Archive, 320x240 to 640x480. (2) Videos without internet: a learner who switched on Use without internet may download a ready video from the course page (Ask first); the portal streams the Bunny MP4 copy (largest height up to policy offline_video_height, default 360) through /learn/video/{root}/offline with X-Offline-Save, the device keeps it in the cache ns-videos for Offline::videoDays (policy offline_video_days, default and most 7), it plays from the device (sw.js cuts Range parts), what is watched offline waits in localStorage and is sent later, it goes at sign-out and when its days are over, and Use without internet lists Downloaded videos with Remove. Downloading is not watching (nothing counted). The offline pack now also keeps the course pages of every term with courses. (3) Learning reports: Platform use (/reports/learning/usage: learners, used in the last 7 days and this term, days of use, opened, finished, practice; down to each learner inside a class) and Lessons and videos (/reports/learning/lessons: each item opened and finished share, most opened first, ignored last), for HQ, LGEA, school and teacher by the existing scope. Tests: ELearningTest 27 pass.
- Before go-live: the two demo videos are cartoons downloaded by the owner; replace them with videos NSUBEB owns or may use.
