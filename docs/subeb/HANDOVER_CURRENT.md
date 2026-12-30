# Current handover

Written for the next Claude Code or Codex session. The verified checkpoint log is in DELIVERY_CHECKPOINT.md. Module details are in 33_PHASE_6_TO_14_IMPLEMENTATION_REPORT.md.

## State on 17 December 2026

- **Phases 6 to 13** are implemented locally and pass their automated tests.
- **Phase 14 preparation** is in place: integration, a daily notices runner, the deployment and pilot plan in 34 and the deferred items in 35.
- **Not done:**
  - browser and device acceptance
  - a phone-camera QR scan
  - the pilot
  - every production gate
- **Requirements source:** `NSUBEB_MASTER_HANDOVER.md` was never found. Requirements came from `../docs/subeb/09_UPDATED_FUNCTIONAL_REQUIREMENTS.md`. If the owner supplies the master handover, compare it with 33 and record any gaps in 35.

## Startup

1. Check the database with `netstat -ano | grep ":3387 "`. It was listening as PID 22232 throughout this session. If it is stopped, start only the dedicated server for `storage/phase5-db` (see 29). Never touch the shared XAMPP services or `storage/dev-db`.
2. Start the app with `php artisan serve --host=127.0.0.1 --port=8013`.
3. Sign in at http://127.0.0.1:8013/login with synthetic `*@example.invalid` accounts. Passwords are not in the repository (see guide 32).
4. Background jobs:
   - The queue is `sync`, so no worker is needed.
   - Schedule `php tools/structure-due.php` every minute.
   - Schedule `php tools/operations-due.php` daily. Neither is installed as a system task.

## Database and tests

- The connection is MariaDB 10.4.32 at 127.0.0.1:3387, database `nsubebdev`, with the runtime account `registry_app` (DML only).
- To make a schema change, run these in order:
  1. `php tools/phase5b-db.php backup` takes a verified backup.
  2. `php tools/phase5b-db.php migrate` applies the migration with the DDL account.
  3. `php artisan migrate:status` must then show the migration as Ran.
- The migrate tool now exits 1 on a failed migration or any pending migration (fixed in Phase 2). Use `DB_DATABASE=nsubebtest` to migrate the test copy.
- `php artisan tinker` hangs in this environment. Use `php tools/ops-db.php <tables>` for read-only checks.
- Run tests with `php vendor/bin/phpunit`. They run only on `nsubebtest`. The Phase 2 full run passed 67 tests and 1887 assertions (storage/p2-final.txt).
- New tests extend `tests/OperationsTestCase.php`, which fails any request that returns a server error.

## Where things are

| Need | Location |
|---|---|
| Module rights, policies, definitions, workflow history, class checks, exports | app/Ops.php |
| Module code | app/Cards.php, Qr.php, Attendance.php, Results.php, Cbt.php, Curriculum.php, Lessons.php, ELibrary.php, ELearning.php, Store.php, Inspection.php, Intelligence.php |
| Routes | routes/operations.php |
| Views | resources/views/operations/ |
| Hub and module settings | app/Http/OperationsHub.php, app/Http/OperationsSettings.php, at /operations and /operations/settings |
| Starter reference values | config/operations.php, managed in Configuration Centre |
| Seeder (non-overwriting) | database/seeders/OperationsSeeder.php |
| Migrations | database/migrations/2026_12_21_000001 to 000007 |

## Security notes

- Every route except /verify requires an authenticated, active session.
- Scope is checked through the existing recursive unit grants. Teacher access to personal data also needs an active teaching assignment.
- Approvals always need a different officer. Configured workflow roles are enforced on the unit path.
- Files are private and served only after authorisation. Types are allowlisted and content is sniffed. Malware scanning is a production gate.
- Card verification is throttled and logged. Handles are random, hashed for lookup and encrypted for reprinting.
- CBT answer keys never reach the browser, and timing is enforced on the server.
- No external calls are made. `Http::preventStrayRequests` remains in force, and notifications are in-app only.

## Dynamic configuration

See CONFIGURATION_REGISTER.md, section "Phases 6 to 13". Every operational value has a portal control. The fixed logic and its justification are listed there.

## Exact next tasks

1. Owner review of this delivery, and supply of the master handover if it exists.
2. Manual browser acceptance with guide 32 and the scenarios in 34. Attach the evidence and update 08.
3. A phone QR scan of a printed card, with `APP_URL` set to the intended domain.
4. Stakeholder decisions listed in 35 and 08: report card format, diary definition, curriculum content, store structure, checklists and indicators.
5. Pilot preparation from 34, and closing the production gates.

Do not restart earlier phases. Do not deploy publicly or load real data without explicit owner approval.

## Document locations, updated 17 December 2026
- The architecture brief is now `portal/docs/NSUBEB_ARCHITECTURE_BRIEF.md` and supersedes the "master handover not found" note above. The roadmap is `portal/docs/NSUBEB_PROMPT_ROADMAP.md` and phase prompts are `portal/docs/PROMPT_NN.md`.
- The Phase 1 audit reports moved from the parent `docs/` folder to `portal/docs/PHASE1_AUDIT_FULL.md` and `portal/docs/PHASE1_AUDIT_SUMMARY.md`.

## Phase 2 state, 17 December 2026 (see portal/docs/PHASE2_REPORT.md)
- **Test database.** `nsubebtest` lives on the same dedicated server. Refresh it with `php tools/test-db.php refresh`. `config/database.php` reads `DB_HOST`, `DB_PORT`, `DB_DATABASE` and `DB_USERNAME` from the environment, and the defaults are unchanged.
- **Migrations.** Migrate dev with `php tools/phase5b-db.php migrate`. Migrate test with `DB_DATABASE=nsubebtest php tools/phase5b-db.php migrate`.
- **Impersonation.**
  - Code: `app/Impersonation.php` (eligibility, guard, start, stop, log), `app/Http/ImpersonationGate.php` (expiry, view mode, banner), `app/ImpersonationBlocked.php`.
  - Routes: `/impersonation` (POST start, GET HQ log) and `/impersonation/stop`.
  - Buttons appear on unit pages and staff and learner profiles.
  - New actions that must never run while impersonating call `\App\Impersonation::guard('code')`.
- **Demo State.** Run `php artisan nsubeb:demo-seed` (idempotent), then `php artisan nsubeb:demo-passwords` (terminal only). Extend `DemoSeed` in every phase. Never create a parallel seeder.
- **My account.** `/account` adds a signed-in password change.
- **Next.** Roadmap Step 3: the KEMIS-style admin shell and the reporting toolkit, after the owner signs off the Step 2 checks.

## Phase 3A state, 17 December 2026 (see portal/docs/PHASE3A_REPORT.md)
- **Admin shell.** `resources/views/layout.blade.php` is the shell, with sidebar, rail and drawer, top bar and banner. Components live in `resources/views/components/`, CSS in `public/admin.css` (tokens) and behaviour in `public/admin.js`. There is no Node build.
- **Menu.** Defined in `config/menu.php` and built by `app/Menu.php`. Each phase adds its pages there with a permission code. Planned items carry `planned` and are never shown.
- **Branding.** `app/Branding.php`, at /configuration/branding. The CSS comes from /brand.css.
- **Dashboards.** `app/Dashboard.php`, shown on /dashboard.
- **Preferences.** POST /preferences, stored in users.preferences.
- **Services stop when the machine or session ends.** Restart them with:
  - If `phase5.err` says "Aria recovery failed" (power cut or the computer switched off while the database ran): first copy the whole `storage/phase5-db` folder. Then, in the stopped folder, move only `aria_log.0000000N` aside and KEEP `aria_log_control`, run `aria_chk --no-defaults --datadir=. -o mysql/*.MAI` (not `-r`: its sort buffer is too small here), start, and `REPAIR TABLE` any mysql table that CHECK TABLE flags. Compare `mysql.db` (11 rows) afterwards. Try it on a copy on another port first. Done on 19 December 2026.
  - Start the database from a window that stays open: it stops with the command window that started it.
  - Database: `powershell -ExecutionPolicy Bypass -File tools\phase5-database.ps1` (dedicated 3387 instance only; the bypass applies to that one command and changes no system setting)
  - Web: `cd public` then `php -d zend_extension=opcache -d opcache.enable=1 -d opcache.memory_consumption=96 -d opcache.max_accelerated_files=12000 -d opcache.revalidate_freq=0 -S 127.0.0.1:8013 -t . ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`. The `-d` options switch on the PHP cache for this server only; pages and the chat answer about twice as fast. Without them everything still works.
- **Next.** Phase 3B reporting toolkit, after the owner signs off the Step 3 shell checks.

## Phase 3B state, 18 December 2026 (see portal/docs/PHASE3B_REPORT.md)
- **Directories.** `app/Http/Directories.php` serves /schools, /lgeas, /learners and /staff. The views are in `resources/views/directories/`.
- **Reports core.** `app/Reports/` holds Definition, ReportResult and Reports (the exporters), plus SchoolsReport, LgeasReport and PeopleReport. Add exports to a page with `?export=pdf|xlsx|csv` and `<x-export-buttons>`. The PDF layout is in `resources/views/reports/pdf.blade.php`.
- **One-click impersonation.**
  - Methods: `Impersonation::candidates`, `defaultMode`, `safeReturn` and `batch`.
  - The modal is `<x-enter-modal>`. Start accepts an optional `mode` and `return_to`. No reason is asked (owner, 19 December 2026).
- **Sample data.** Expected counts are in docs/SAMPLE_DATA_EXPECTED.md (Phase 4A; formerly DEMO_STATE_EXPECTED.md). Sample exports are made with `php tools/phase3b-samples.php`, which writes to storage/review/phase3b.
- **Test database.** Never run nsubeb:demo-seed directly on nsubebtest. Tests seed it inside their transaction. If the base is polluted, rebuild it from the Phase 2 dump as recorded in DELIVERY_CHECKPOINT C12.
- **Pages that still use the older body markup inside the new shell.** Registry pages (/registry/*, Configuration Centre), the operations modules (attendance, results, CBT, curriculum, lessons, cards, store, inspection, intelligence, e-library, e-learning, settings) and the impersonation log. They have the new fonts, colours, cards and tables, but not the new stat, tile or entity patterns.

## Phase 4A state, 18 December 2026 (see portal/docs/PHASE4A_REPORT.md)
- **Standards pages.** `app/Standards.php` serves /standards/{calendar, levels, school-types, subjects, class-subjects, grading, formats, behaviour}; views in `resources/views/standards/`. Menu section "Academic standards" (HQ only).
- **Calendar guard.** `app/AcademicCalendar.php`: `assertWritable($term|$session, $activity)` and `assertDayWritable($day, $activity, $session)`. Lifecycle via `setStatus` and `makeCurrent`. The lock matrix is the `calendar_policy` definition at HQ.
- **Seed.** `app/Console/Commands/DemoSeed.php` (organisation, accounts, sample people, retirement) and `app/Seeding/AcademicStandards.php` (levels, types, subjects, curriculum, grading, formats, behaviour, calendar). Expected counts: docs/SAMPLE_DATA_EXPECTED.md.
- **Commands.** `nsubeb:sample-purge [--dry-run]` retires sample people. `nsubeb:demo-passwords` now covers only the current sample accounts (DemoSeed::logins) and no longer reactivates retired ones.
- **Second officer.** Policy `standards_second_officer` (default 1): an HQ scheme made on /results/schemes must be published by a different officer from its drafter. Grading systems and the result formats by level are exempt (owner decisions, 19 December 2026). Older tests now publish their schemes as the `hq` fixture.
- **Platform fixtures kept active.** platform@example.invalid and hq@example.invalid stay active (assignments at HQ). The seed needs an active platform administrator.
- **Sessions are names; terms have vacation, resumption and times school opened only** (owner corrections, 18 December 2026). HQ creates a session by name only (2027/2028) and a term by number (First, Second or Third Term), vacation date, next-term resumption date and times school opened (`catalog.days`; blank = computed via `AcademicCalendar::timesOpened`). Internal term start and end are derived by `AcademicCalendar::deriveTermDates` (previous resumption to own vacation); the session span by `spanFromTerms`. Mid-term columns are unused. `Attendance::workingDays` has a `$whole` flag for planned spans.
- **Deleting a session** (owner request, 18 December 2026). HQ can delete a session added by mistake, with its terms, only while nothing uses it (see `AcademicCalendar::deleteBlockers`); the audit `calendar.session.deleted` keeps the rows. The calendar page and session lists show active sessions only, so retired QA sessions from tools/registry-qa.mjs (Phase 5, inactive since the Phase 4A seed) no longer appear.
- **School types** (owner list, 19 December 2026): ECCE, Primary school without ECCE, Primary school with ECCE, Junior Secondary School (`AcademicStandards::TYPES`). `AcademicStandards::removeOtherTypes()` runs after the sample schools in nsubeb:demo-seed and deletes every other type nothing uses (Integrated and Special education were deleted on dev). Basic school and the two QA practice types remain inactive and unlisted because retired DEMO, DEV and QA schools and school history use them. The 8 sample primary schools moved to Primary school with ECCE through the school profile save (school_changes keeps the former type). Backup before that dev change: storage/app/private/restore5b74206fef2e.sql (94 checksums).
- **Deleting standards items** (owner request, 18 December 2026). Every standards page has a Delete button (`resources/views/standards/_delete.blade.php`). `Standards::usage($table, $row)` lists what uses an item; delete is refused while the list is not empty. Draft definition versions can be deleted; published ones cannot.
- **Modals on standards pages** (owner request, 18 December 2026). Every edit, add, close, reopen and delete-session form on /standards opens in a modal through `<x-modal-button>` (resources/views/components/modal-button.blade.php, using `<x-modal>`), not an inline fold-out. Edit and Delete sit side by side; the delete confirmation says only that item is deleted.
- **Refused forms showed raw CSS (fixed 18 December 2026).** Laravel stores the last GET as the previous page, and a refused form redirects there. Every page loads /brand.css (and branding images) afterwards, so refused forms anywhere in the app returned to the stylesheet. `App\Http\StartSessionForPages` (bound in AppServiceProvider::register) does not store those asset URLs. Test: Phase4ATest::test_a_refused_form_returns_to_its_page_not_to_the_stylesheet.
- **Calendar layout.** Each session is one panel (name and status left, buttons right); First, Second and Third Term always show as three cards, a missing term as a dashed card with its own Add button. New session is a button in the card header.
- **Owner follow-up (18 December 2026, later).** Codes, order and short names are generated (`Standards::autofill`, `makeCode`, `makeShort`); no standards form asks for a code. Subjects carry a classification (catalog `subject_category`: Core, Optional) and can be added many at once. Class subjects are a school module: `app/ClassSubjects.php`, views `resources/views/class-subjects/`, routes /class-subjects, /class-subjects/{class}, /class-subjects/{class}/assign. HQ (menu Academic standards > School class subjects) and LGEA see it read-only; they assign for a school by impersonating a school user in act mode. HQ auto-assigns from the curriculum on /standards/class-subjects. Deactivated class subjects are left out of results and lesson notes. The pre-close checklist is `App\Reports\ChecklistReport` with PDF and Excel. Toasts show top right. Repeating form rows are `data-rows` behaviour in public/admin.js. Tests: tests/ClassSubjectsTest.php.
- **Blade note.** `@endif` written straight after `</x-slot:actions>` is not compiled (it stays as text and the view fails with "unexpected end of file"). Put a line break or space between them.
- **Dev calendar now.** On 18 December 2026 the owner closed 2026/2027 and made 2027/2028 current on dev. 2027/2028 has no current term yet; open one on /standards/calendar before testing term-based pages.
- **Mid-term columns dropped** (owner decision, 18 December 2026): migration 2026_12_25_000002 on dev and test; backup storage/app/private/restore5bff813357c9.sql (94 checksums). The 2026_12_24 migration's down() now skips columns that are gone.
- **Compare terms** (owner request, 18 December 2026): /compare, `app/Http/Comparison.php`, `app/Reports/CompareReport.php`, view `resources/views/operations/compare.blade.php`. Defaults to the latest started term and the same term in the two sessions before it. Sessions compare date-based figures; performance, pass rate, results and lesson coverage need terms. Tests: tests/CompareTest.php.
- **Retired test schools: deletion paused for the owner** (18 December 2026). 10 inactive schools: DEMO-DPS, DEMO-NMP, DEMO-JSN, DEMO-SCP, DEMO-SBS, DEV-A1, DEV-A2, DEV-B1, qa209610, qa226702. DEV-A1 holds the Phase 5 registry performance data (16,146 enrolments); all together 16,294 people linked to nowhere else, 20 users with role assignments, 64 appointments, 66 postings, movements, registry files and unit history. The hidden types Primary school and Basic school are also referenced by school_changes history of the active sample schools (22 and 2 rows), so deleting the schools alone does not free them.
- **Assign subjects form** (owner request, 18 December 2026): /class-subjects/bulk, `ClassSubjects::bulk` and `saveBulk` (POST /class-subjects action=bulk), view resources/views/class-subjects/bulk.blade.php. Office mode for HQ and LGEA (levels, no teachers), school mode for schools (classes, teacher required or "No teacher yet"). "All" ticks per group: `data-check-all` / `data-check-group` in public/admin.js. Green buttons: `.btn-success`.
- **Class subjects by class level** (18 December 2026): table `level_subjects`; pages /class-subjects (classes of the school with their arms), /class-subjects/level/{level}?school= (subjects, activate/deactivate/delete, arms and teachers), /class-subjects/{arm}/assign (an arm's teachers), /class-subjects/bulk (assign form). /class-subjects/{arm} redirects to its level page. `class_subjects` no longer exists; use `ClassSubjects::ofClass($class)` for a class's subjects. A named `school` the user cannot see is a 404 (never a fallback).
- **Database start after a restart** (19 December 2026): the computer restarted and the dedicated server then crashed at start, right after a clean InnoDB recovery (os0file.cc line 6132, "Failing assertion: slot"). It starts and stays up with native async I/O and the buffer pool preload off; `tools/phase5-database.ps1` now passes both switches and waits for the port. CHECK TABLE was OK on all 94 tables of nsubebdev and of nsubebtest. An identical copy of the data folder, made before the second start, is in `storage/phase5-db-copy-20261219` (1.3 GB); the owner may delete it once satisfied.
- **Deleting a session, current rule** (18 December 2026): any session without records can be deleted, whatever its status, and no reason is asked. `AcademicCalendar::deleteBlockers` lists the records that stop it (classes, learners, anything that references the session or its terms, and standards that name it).
- **Sessions are paged** (19 December 2026): /standards/calendar shows 5 sessions a page (`Standards::SESSIONS_PER_PAGE`), each with its three terms, newest first by name. Saving returns to the same page; a new session opens on the page that lists it.
- **Weekend test runs**: registers are refused on Saturdays and Sundays, so AttendanceTest and IntelligenceTest set the clock to the Friday before when run at a weekend.
- **Grading systems** (owner request, 19 December 2026): `app/Grading.php`; pages /standards/grading, ?system=CODE (grades), &add=many (several at once); views standards/grading, grading-system, grading-add, _system, _grade, _grade-row. `Results::scheme($sheet)` is the only way to read a sheet's scheme: it applies the grading in use, or the version pinned at approval (`result_sheets.grading_id`). Comment results store the grade's number and the teacher's words (`scores.note`) in the score component "comment". Migration 2026_12_26_000001; backup storage/app/private/restore5b19988d969b.sql (94 checksums). Tests: tests/GradingTest.php.
- **Backup tool and mysql.db** (19 December 2026): after the crash, CHECK TABLE mysql.db reports "Size of indexfile is: 32768 Expected: 24576" with final status OK. All 11 grant rows read correctly. tools/phase5b-db.php accepts only that warning. The table was not repaired.
- **Closing and reopening need a reason again** (19 December 2026): the rule had been lost with the session-delete change; the full suite caught it. Deleting a session still asks for none.
- **Result formats** (owner requests, 19 December 2026): `app/ResultFormat.php`; views standards/formats and _format. Change format and preview are modals on /standards/formats, which also lists the format of every session (`ResultFormat::archive`). The body's `type` is marks or comments, `after` is the session after which it starts; `ResultFormat::for($education, $session)` gives the format of a session. `Results::tabulate` is the calculation without database reads (also used by the preview). The report card is operations/result-card (screen and PDF): comment layout, affective and psychomotor skills when rated, otherwise the traits as placeholders. Approvers can correct a submitted, approved or released result with a reason (`result_revisions.old_note`, `new_note`). Migrations 2026_12_27_000001 (backup restore5b6a4f4982ee.sql) and 2026_12_28_000001 (backup restore5b28e081afeb.sql), both in storage/app/private with 94 checksums. Tests: tests/ResultFormatTest.php.
- **Old sessions never change** (owner rule, 19 December 2026): `Results::lockOld`, migration 2026_12_28_000003 (`result_labels`, `result_sheets.labels_id`, `result_sheets.school`). Anything new that a report card reads from a setting must be added to `Results::labels` and applied in `Results::card`. Test: ResultFormatTest::test_no_later_change_reaches_an_old_session.
- **Behaviour and comments page** (19 December 2026): `app/Behaviour.php`, views standards/behaviour, _skill-row, _rating-row, _comment-row, _comment-fields. /results offers the ready comments that fit each learner's average to class teachers and head teachers (`Behaviour::suggestions`). Tests: tests/BehaviourTest.php.
- **Bulk learner admission** (19 December 2026): `app/BulkAdmission.php`, views admissions/school, bulk and paper, public/admission.js. Three ways into one set of rules (`admit`): table, Excel template, AI photo. A photo only fills the table; the officer checks and admits. `people.birth` may now be empty for learners and `people.religion` is new. Head teachers and EMIS officers received learner.create and learner.enrol. Learners cannot be admitted before the session has begun (`Education::place`).
- **AI** (19 December 2026): `app/Ai.php`, config/ai.php, view operations/ai. Outgoing requests stay blocked except to the addresses in config/ai.php (AppServiceProvider); in tests those are blocked too, so use `Http::fake`. No real key has been entered and no real service has read a page yet.
- **Arms** (owner decision, 19 December 2026): `app/ClassArms.php`, view class-arms, table `school_arms`, `class_groups.arm`. The school registers arms per class level, once; `ClassArms::group` makes the class of a session and `prepare` makes all of them for the current session. Make classes only through `ClassArms::group`. HQ and LGEA offices register arms for their schools directly (owner, later the same day). Test: tests/ClassArmsTest.php.
- **Learner user IDs and sign-in** (owner decisions, 19 December 2026): `app/LearnerNumber.php` (table `school_numbers`) makes STU / year admitted / local government-school code / number; `people.identifier` and `users.username` hold it and it never changes. `app/LearnerLogin.php` (table `learner_logins`, password encrypted with APP_KEY as in KEMIS, so changing APP_KEY means new passwords) opens the account in `Education::register`, shows and changes passwords, prints cards. `enrolments.admission` is the school's own optional number. Policy `learner_password_schools` (0 at first) lets LGEA offices and schools change passwords. Archiving or closing an enrolment closes sign-in; a transfer moves the learner role. nsubeb:demo-passwords leaves learners out. Staff IDs of the same kind come later. Tests: LearnerNumberTest, LearnerLoginTest.
- **Promotion** (owner request, 19 December 2026): `app/Promotion.php`, table `promotions` (one live decision per learner and session). The next class is the level's progression. Decisions for a session that has not begun wait; `Promotion::due` carries them out when HQ makes the session current and when a school opens Promotion or Bulk admission. Before real use, run it every night from a scheduled command, because the statewide run can be long. Undo works until scores or attendance exist in the new class. Primary 6 learners finish the school and the junior school takes them in with the same user ID.
- **Enrolment figures** (same day): `app/Reports/EnrolmentReport.php` reads the counts once for all tables and exports. The current session counts who is enrolled now, an earlier one everybody who was in a class. `people.orphan` is new. Never add age limits (owner). Test: tests/PromotionTest.php.
- **Charts, poster and zones** (owner request, 19 December 2026): `app/Reports/EnrolmentCharts.php` (SVG, shared by page and PDF; the PDF library knows the font only as lowercase `helvetica`), `app/Zones.php`, tables `zones` and `units.zone_id` (they hold the political wards since C39; page /wards). `EnrolmentReport::areas` compares local governments, then wards (schools when there are none), then schools, then classes. Test: tests/EnrolmentChartsTest.php.
- **Transfers and records** (owner request, 19 December 2026): `app/Transfers.php`. Uses the `movements` table (stage acknowledge, or approve when policy `transfer_approval` is 1). The older review steps of /registry/learner still work for requests made there. `Transfers::carry` moves what must follow a learner; add new per-school learner data there. Test: tests/TransferTest.php.
- **Enrolment over the sessions** (owner request, 19 December 2026): `app/Reports/EnrolmentTrend.php` asks `EnrolmentReport` for each session, so the figures agree with that session's own page. At most 30 sessions, 13 in a chart. Test: EnrolmentChartsTest.
- **Staff and learners** (owner request, 19 December 2026): `app/Reports/StaffingReport.php`. A teacher is posted, has work that counts as teaching and active employment. Test: EnrolmentChartsTest.
- **Fuller demo data** (owner request, 19 December 2026): `php artisan nsubeb:demo-fill`, optionally `--lgea=LGEA-LAFIA --zones=3`. A finished school is never touched twice, so a stopped run is continued by running it again. Test: tests/DemoFillTest.php.
- **Next for learners:** editing date of birth, passport, parent or guardian, height, disability and other details after admission (owner said later).
- **nsubebdev runs in 2025/2026 on purpose** (owner request, 19 December 2026), so the owner can test promotion into 2026/2027, which is planned and empty. Do not run nsubeb:demo-seed or nsubeb:demo-fill on nsubebdev until the owner has finished: demo-seed opens 2026/2027 and puts a class into it, demo-fill expects 2026/2027 to be running. To move on, HQ makes 2026/2027 current under Sessions & terms. The seeds and SAMPLE_DATA_EXPECTED.md still describe a new database, where 2026/2027 is current.
- **Dropout and repeat reasons** (owner, 19 December 2026): `app/PromotionReasons.php`, catalog types `dropout_reason` and `repeat_reason`, page /promotion-reasons. One reason for each learner, sent as `reasons[outcome][person]`. Never add a free-text reason. The lines in the window are `resources/views/promotion-why.blade.php`, shown and hidden by `data-check-for` in public/admin.js. All promotion windows share one form, so never put `required` on a field in them.
- **Graduation and certificates** (owner, 19 December 2026): `app/Certificates.php`, `app/CertificateArt.php` (A4 portrait, every position is in this file), `app/Barcode.php`. Promotion outcome `completed` is shown as "Graduated" and issues the certificate. A certificate keeps its own copy of all it prints, so later changes never reach it. The check code is stored hashed and encrypted. Public check: /verify, 30 tries a minute. Graduates can still sign in; dropouts cannot. Sample learners' certificates say SAMPLE.
- **Before real certificates are printed**, `APP_URL` must be the real public address, because the QR code carries it. Outside production the QR uses the address in the browser.
- **Staff onboarding** (owner, 20 December 2026): `app/BulkStaff.php` extends `app/BulkAdmission.php` (table, Excel, paper and photo are shared; `public/admission.js` serves both pages). `Education::register('staff', ..., true)` is the short way in: right `staff.onboard`, no designation yet, and a login at once. The old registry form and Excel import give a user ID but no login; "Make their logins" on /staff/logins does that.
- **Staff record**: `app/StaffRecord.php`. Four parts, each saved alone. `asked()` decides what applies to a person and so how complete the record is (`staff_details.complete`). After the office marks a record as checked, the person can no longer change qualifications, employment and designation. Only the office sets names, birth date, gender, category and head teacher.
- **Staff accounts**: role `teacher` for teaching staff, `staff-member` for others, always at the present school only (`StaffLogin::belong`). A school never sees or changes the password of an account with more rights.
- The old one-person transfer on the registry page still works beside /staff/transfers; both use `movements`.
- **Marks and e-learning** (20 December 2026, report: docs/PHASE_MARKS_ELEARNING_REPORT.md).
  - Marks: `App\Marks::write` is the only way a score is written. `MarksPages` (grid), `MarksExcel`, `MarksScan` (with `AiExtractor`), `MarkBatches` (preview, confirm, undo). "Marks officer" means the rights `results.enter` and `classes.all`.
  - Central content: `App\Content` (who may write, the workflow, versions), `ContentPages`, `LearningItems` (lessons, videos, what teachers add), `Questions`, `QuestionImport`.
  - Tests: `App\Cbt` makes and transfers tests, `App\Attempts` runs every attempt. `Cbt::visible` is the only list of tests a learner may know about.
  - Learners: `App\Learn`, `App\Progress` (streak and mastery), `App\LearnerOptions::mine` (class and subjects).
  - Video: `App\Bunny`, webhook `/webhooks/video`.
  - Reports: `App\Reports\LearningReport`, `App\Reports\QuestionStatistics`.
  - Scripts: public/cbt.js, lesson.js, math.js, marks.js; KaTeX, Quill, tus-js-client and player.js are in public/vendor with their licences.
  - `php artisan nsubeb:demo-learner {user ID}` prepares one learner for practice, two graded examinations and the report sheet (development only; see SAMPLE_DATA_EXPECTED.md).
  - **E-library and school courses** (20 December 2026): `app/ELibrary.php`, `app/ELearning.php`, views in resources/views/library and resources/views/operations/{elearning,elearning-learner,course}.blade.php, samples in `App\Seeding\LibrarySeed`. See C32.
  - `nsubeb:demo-seed` keeps the session headquarters chose, so it can be run on nsubebdev in 2025/2026. The owner's promotion decisions there were not changed.
- **Customer service chat** (20 December 2026, see C33): `app/Support.php` (visitor), `app/SupportDesk.php` (KEMIS team), `routes/support.php`, `public/chat.js` and `public/chat.css` for both sides, views in resources/views/support, `App\Reports\SupportReport`, samples in `App\Seeding\SupportSeed`. Roles `kemis-support` and `kemis-support-lead`. A chat or its file is read only through `Support::mine()` or the right `support.answer`; nothing works while impersonating. Browsers allow the microphone only on 127.0.0.1 or https.
  - **The assistant** (C34): `app/SupportBot.php`, answers in `support_answers`, questions in `support_questions`. Every new way to call the AI from the chat must go through `SupportBot::reply`, which masks the text and checks the reply.
- A `hidden` element is now always hidden (`[hidden]` in public/admin.css), and tables break lines only between words.

## Public website and management staff (C36, 20 December 2026)

- Edit on screen at /admin/website (KEMIS and SUBEB administrators). Parts and fields are in config/website.php; content is in web_entries / web_revisions / web_media through App\Publishing and App\Http\WebsiteMedia::keep.
- Pictures are entries of the type `picture` with a place (banner, story, about, welcome, page). See docs/WEBSITE_PICTURES.md.
- A department page places its text by WebRevision::parts(): introduction, "- Name: text" lists as cards, "- text" lists as the contact box.
- No inline styles on public pages: the security policy blocks them.
- Waiting for the owner: names to confirm, texts of the departments to be read by the directors, address of the WhatsApp channel, real pictures of schools.
- Management staff: App\OfficeStaff, App\Reports\OfficeStaffReport. Lists of departments and designations at /staff-lists. The LGEA departments are our assumption.

## Shared notes, the app without internet, wards (C37 to C39, 20 December 2026)

- **Shared notes:** `app/SharedNotes.php`, views in resources/views/shared. `SharedNotes::choose` decides the official note; call it after anything that changes a score.
- **Offline, server:** `app/Offline.php` (what a device may keep), `app/Http/OfflineReplay.php` (work sent later, taken once), `Attempts::offline` (practice), `Marks::clashes` (marks changed by somebody else). A request with the header `X-Offline-Save` only saves a page: it must not count as reading or as activity.
- **Offline, browser:** `public/sw.js`, `offline.js`, `offline-hub.js`, `practice.js`, `book.js`. A form that may wait gets `data-offline="Title"`. A new page that should open without internet goes into KEEP in sw.js and into the lists in `App\Offline` or `Learn::offlinePages`. A new file in SHELL needs a new name of STATIC.
- Service workers work only on https and on 127.0.0.1.
- **Wards:** `App\Zones`, `resources/wards.php`. In the code they are still called zones.

## Staff email and messages (C41, 21 December 2026)

- **Addresses:** only through `App\StaffEmail` (make, change, own, account, reach). Board addresses are unique and never reused. Every new member of staff gets one in `Education::register`.
- **Emails:** only through `App\Mailer` (frame with logo and rights line, purifier, Brevo). Typed messages: `App\StaffMail`, views resources/views/mail, `public/mail.js`. Audiences: all staff in the officer's offices and schools, a group (place, department, work) or chosen people.
- **Going live at InterServer:** (1) a Brevo account; verify the domain nsubeb.com with the SPF and DKIM records Brevo gives; confirm the sender address; (2) the key goes in .env after `BREVO_API_KEY=` and nowhere else; add the server's IP in Brevo if it asks; (3) cron: `* * * * * php /path/to/portal/artisan nsubeb:mail-send`; (4) make the real @nsubeb.com mailboxes at the host, then tick "The mailboxes of these addresses work" at /mail/settings; (5) add the public domain to `trustHosts` in bootstrap/app.php; the logo and pictures show in emails only once the site is on a public https address.
- The two named officers are at headquarters with placeholder birth dates (01/01/1970): correct them on the staff record.

## Bell, windows, KEMIS credit (C42 to C44, 21 December 2026)
- A new kind of notification goes into `App\Notices::for` (it shows in the bell); never a box on the dashboard.
- Never `alert`, `confirm`, `prompt` or `beforeunload`: use `Ask`, `AskText`, `Tell` and `Unsaved` from public/ask.js (loaded in the admin layout, the website and the sign-in page).
- A new PDF goes through `Branding::stamp`, a new report workbook through `Branding::sheets`.
- Earlier schools and offices: table service_history, `StaffRecord::service`. A posting is still changed only by an office.
- A new PDF is sent with `Content-Disposition: attachment`. A link or button for it either uses export=pdf / format=pdf, a path in the list PDF in public/ask.js, or carries `data-pdf`; then the portal asks before the download.

## School register (C50, 21 December 2026)
- The schools on dev are NSUBEB's register with official codes: `php artisan nsubeb:school-register "<file.xlsx>" --dry-run`, then with `--retire-others` to close every school not in it and archive the sample people. A second run adds only new codes.
- Ward names of the register are mapped in resources/school-register-wards.php; schools with "Unknown" ward wait for the LGEA at /wards.
- Start the database only with tools/phase5-database.ps1. Native async I/O must stay ON (with it off, large tables lost page writes on 21 December 2026); the database was rebuilt from a dump that night and backups verify again. If the server dies silently, start mysqld with the same arguments and --console to see why. The old data folder is kept offline at storage/phase5-db-before-rebuild (with the 61 old check copies); delete it only with the owner's approval.
- No sample learners or staff are left; the earlier list (NSB- codes) is closed.

## Real schools and wards (C47, C48, 21 December 2026)
- The schools are NSUBEB's own list: `php artisan nsubeb:school-list "<file.xlsx>" --dry-run` first, then without --dry-run. A later list adds only the schools that are new. Codes NSB-<LGA>-<nnnn> are provisional (extra.provisional_code) until NSUBEB gives official codes.
- Wards: resources/school-wards.php suggests a ward from the INEC 2015 polling units. Schools show "Suggested" at /wards until the LGEA saves or confirms them. A school that changes ward in any way loses the mark.
- The sample schools (NS-, SMP-) are closed. nsubeb:demo-seed refuses on dev now; tests still run it on nsubebtest. Sample people in the real schools come from `nsubeb:demo-fill --real` and are retired with nsubeb:sample-purge before go-live.
- The sample school logins (cpk.head, cpk.teacher, lep.head and the others) are switched off with their schools. HQ and LGEA logins work.
- Every download is asked first in our own window (public/ask.js, list FILES). A new download link uses export or format, a path in that list, a `download` attribute or `data-file`.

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

## Online demo (C56, 22 December 2026)

- Live at https://nsubeb.org on the VPS 163.245.204.69, next to the owner's kermels app. See DELIVERY_CHECKPOINT.md C56 and docs/subeb/GOING_ONLINE.md.
- Log in to the server: `ssh -i %USERPROFILE%\.ssh\nsubeb_root root@163.245.204.69`, then `su - nsubeb` and `cd ~/portal`.
- Update: commit and push on dev, then on the server as nsubeb `bash tools/server-update.sh` (backs up the database to ~/backups first).
- The server .env holds production values; never copy the dev .env over it.

## Learning, offline and the database (C57, 26 December 2026)

- Learners: My Learning shows My subjects; a subject opens /learn/course/{subject}/{term} with the tabs Videos, Reading, My teacher, Practice. PDFs open only in /learn/read/{id}.
- Use without internet: one "Download everything" (pages, PDFs, teacher notes, practice, all Bunny videos) for offline_days (7).
- Online demonstration (30 December 2026): one session, 2025/2026, Second Term current; 2026/2027 is hidden. DEMO_SITE=true in the server .env only. Sample data: nsubeb:demo-fill --real --one-session [--type=primary-eccde] [--per-lgea=N], nsubeb:demo-usage, nsubeb:demo-results. Remove with nsubeb:sample-purge before real use.
- Sign-in lasts signed_in_days (7) on the same device. Never rename the ns-static-2 cache in public/sw.js: a new name throws away the scripts downloaded pages need.
- Reports: /reports/learning is now Learning progress by subject; Practice is /reports/learning/practice.
- Videos come only from Bunny (owner decision, 26 December 2026: no YouTube links). The YouTube items and the code that played them were removed the same day; App\Bunny::embed gives the Bunny player.
- Start the dev database by double-clicking tools/start-database.cmd (it opens a window of its own; keep it open) and stop it with tools/stop-database.cmd before the computer shuts down. A process started by an assistant session or a PowerShell window dies with it, and a hard stop damaged the database on 22 and 26 December.
- Tests: OperationsTestCase opens the closed DEV-* demo units inside each test's transaction, so the suite runs on a copy of today's data.
