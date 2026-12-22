# Phase 1 audit summary

Read-only audit, 17 December 2026. Evidence: `docs/PHASE1_AUDIT_FULL.md`. `docs/NSUBEB_ARCHITECTURE_BRIEF.md` was not found, so the Phase 1 instruction served as the requirements.

## 1. Directory & stack

- **KEMIS (original):** `NSUBEB/`, the root. Laravel 12.49.0 on PHP 8.2.12 with Breeze, dompdf 3.1.1, maatwebsite/excel 3.1.67 and no permission package. Its database `u8` is on the shared XAMPP 3306 and was not contacted. Only 7 migrations exist; most tables have no migration.
- **NSUBEB (active):** `NSUBEB/portal/`. Same Laravel and PHP. dompdf, excel, phpword, intervention/image and its own RBAC tables. A dedicated MariaDB 10.4.32 at 127.0.0.1:3387 holds `nsubebdev`, hardcoded in `config/database.php`. There are 92 tables.

## 2. KEMIS: reusable components

| Feature | Path | Reuse/adapt/rewrite | Notes |
|---|---|---|---|
| Central subject list | `Backend/Subject/SubjectController.php` | Adapt | Concept only |
| Subject-class-teacher assignment | `RoutineSetup/AssignSubjectController.php` | Adapt | No approval step |
| Grade bands, CA setup | `GradeMarkController`, `ContinuousAssessmentController`, `ResultSetupController` | Adapt | Not versioned |
| Report card layouts | `views/backend/report/class_marksheet/*_ca_class_print` | Adapt | Layout only |
| Broadsheet layout | `Report/BroadSheetController.php` | Adapt | Layout only |
| Login by ID or phone or email | `Requests/Auth/LoginRequest.php` | Adapt | Pattern only |
| Session placement history | `assign_students`, `promoteStudent` | Adapt | One row per session |
| Learner admission, single and bulk | `LearnerManagementController` | Rewrite | PINs, IDs, scoping |
| Sessions and terms | `SchoolSessionController` | Rewrite | Three fixed terms |
| Per-school classes | `SchoolClassesController` | Rewrite | No statewide levels or arms |
| Marks and result calculation | `Marks/*`, `Report/*` | Rewrite | Float, duplicated, no validation |
| Attendance | `LearnerAttendanceController` | Rewrite | One count per term |
| CBT | `E_Exams/*` | Rewrite | Answer key exposed |
| Publication | `PublishResultController` | Rewrite | Gated by payment |
| ID cards | `IdCardController` | Rewrite | No QR or verification |

## 3. KEMIS: security issues not to copy

- **CBT answer key in the browser:** `cbt_exam.blade.php:971 @json($quizQuestions)` includes `is_correct`. The timer is client-side only.
- **CBT submission checks nothing:** `postQuiz` has no eligibility or deadline check, and `updateOrCreate` permits resubmission.
- **Recoverable passwords:** learner, guardian and staff PINs and passwords are stored with `Crypt::encrypt` and decrypted for display.
- **Weak PINs and IDs:** PINs are `rand(10000,99999)`. Learner IDs are the last id plus one, which is race-prone.
- **Hardcoded role names:** designation strings, used inconsistently (`'Headteacher'` and `'Head Teacher'`).
- **Unsafe impersonation:** started by GET, with no audit, no session regeneration and no time limit.
- **Missing school checks:** learner, class and subject IDs are not checked against the school in admission, promotion and marks. `Quiz::assignExam($request->all())` takes `school_id` from the client.
- **Unchecked scores:** there is no range validation, and any number becomes a float.
- **Mass assignment:** `User::$fillable` includes designation, usertype, school_id and status.
- **External processors:** data goes to Groq AI. Publication is billed through Paystack.

## 4. NSUBEB current data model

- **Organisation:** `units` (kind hq, department, unit, lgea or school, with `parent_id`), `org_edges`, `unit_history`, `planned_moves`, `lgas`, `classifications`, `school_profiles`, `school_levels`.
- **Users and roles:** `users` (email login), `roles`, `permissions`, `permission_role`, `assignments(user, role, unit, revoked_at)`, `audit_events`.
- **Reference data:** `catalog`, a typed statewide reference table holding levels, sessions, terms, weeks, subjects, statuses and workflows.
- **Academics:** `class_groups(unit, session, level, name)`, `class_subjects(class, subject)`, `teaching(class, person, subject)`.
- **People:** `people` (permanent `identifier`, `user_id`), `enrolments`, `placements`, `postings`, `appointments`, `movements`, `guardians`, `guardian_links`.
- **Results:** `definitions` (versioned schemes), `result_sheets`, `scores`, `behaviour_ratings`, `result_comments`, `result_revisions`, `questions`, `cbt_tests`, `cbt_attempts`.

## 5. Architecture verdict

1. **Statewide class levels — CORRECT.** Catalog `level` rows sit under `education` and are referenced by `class_groups.level`.
2. **School class offerings — PARTIAL.** `class_groups` are per school and session, but there is no offering entity, and `school_levels` is not enforced at class creation.
3. **Arms — MISSING.** An arm exists only as text in `class_groups.name`.
4. **Central subjects — CORRECT.** Catalog `subject` is managed at HQ through references.manage.
5. **Class-subject approvals — MISSING.** `class_subjects` is inserted directly by the school's academic.manage holder.
6. **School subject selection — PARTIAL.** Schools attach any central subject to a class, with no level validation or approved list.
7. **Learner permanent ID + history — CORRECT.** `people.identifier` is a unique ULID. `Education::history` closes and appends dated rows.
8. **Dynamic RBAC — CORRECT.** Permission codes on roles at units are editable in /access. The only protected role is `platform-super-administrator`.
9. **Server-side jurisdiction scoping — CORRECT.** Recursive `Registry::units` drives every lookup and check, and cross-unit denial is tested.
10. **Impersonation — MISSING.** No login-as code exists in the portal.

## 6. Module status

| Module | Exists? | Works? | Connected to shared academic structure? | Notes |
|---|---|---|---|---|
| Registry and bulk Excel admission | Yes | Tests pass, live preview succeeded | Yes | Email-only login. HQ creates learner accounts singly |
| Schemes, lesson notes, diary | Yes | Tests pass | Yes (level, subject, term, class) | No dev data |
| Attendance | Yes | Tests pass | Yes (class_groups, placements) | No dev data |
| Results and report cards | Yes | Tests pass | Yes | No dev data |
| CBT | Yes | Tests pass | Yes | Multiple choice only, no practice mode |
| ID cards and QR | Yes | Tests pass | Yes (postings, enrolments) | Not phone-scanned |
| E-library and e-learning | Yes | Tests pass | Yes | No dev data |
| Inventory | Yes | Tests pass | Units only | No dev data |
| Inspection | Yes | Tests pass | Units | No dev data |
| Intelligence | Yes | Tests pass | Yes, live queries | Per-school loops |
| Website and CMS | Yes | Tests pass | Not applicable | 1 entry in dev |

"Tests pass" means the recorded run in section 7. Nothing is browser-verified.

## 7. Test baseline

- **Portal: not run in this phase.** `phpunit.xml` does not override the database, so tests run against dev `nsubebdev` in rolled-back transactions. No testing database exists.
- **Portal: last recorded run.** `portal/storage/d-final.txt`, today at 16:41: **61 tests, 1757 assertions, 0 failures, 0 errors.** No code file has changed since that run.
- **KEMIS: run on in-memory SQLite.** **25 tests, 6 assertions, 5 passed, 19 errors, 1 failure** (`RegistrationTest::test_new_users_can_register`). Stock Breeze tests insert a `users.name` column KEMIS lacks.

## 8. Documentation claims not supported by code

1. **Policy with no effect:** the `lesson_review_days` policy is advertised as a control but is never read.
2. **Workflow role not enforced:** the `diary-entry` workflow role is advertised but never enforced.
3. **Separation of duties overstated:** "Approvals always need a different officer" is false for publishing card designs, assessment schemes, checklists and schemes of work.
4. **Public routes understated:** "Every route except /verify requires a session" applies only to `routes/operations.php`. The website and login routes are public.
5. **Learner access overstated:** no ID login and no bulk learner accounts, which the docs omit.
6. **Stale register row:** row 3 of the 08 register says scheduled restructuring is absent, but `planned_moves` exists.
7. **Done means automated only:** "done" claims rest on automated tests, with no browser or device evidence.

## 9. Top 10 risks / blockers

1. The architecture brief is missing.
2. There is no isolated testing database. Tests run against the dev database.
3. No arm records or class-subject approval, and every module keys on `class_groups`, so a redesign ripples through all of them.
4. There is no learner login by ID and no bulk learner account creation.
5. The migration tool exits 0 when a migration fails (`tools/phase5b-db.php:44`).
6. Separation of duties is inconsistent for publishing versioned definitions.
7. Some advertised configuration does nothing: `lesson_review_days` and the `diary-entry` workflow.
8. Zero browser or device acceptance, and no phone QR scan.
9. Statewide performance is untested. Intelligence and attendance loop per school.
10. The dev database is unrepresentative: 16k synthetic learners, 2 classes, 2 placements, no operational data.

## 10. Recommended order of fixes

1. Supply the architecture brief. Create an isolated test schema on port 3387 and point the test bootstrap at it.
2. Fix the migrate tool's exit code and add a post-migration status check.
3. Redesign the academic structure:
   - school class offerings of statewide levels, enforced against `school_levels`
   - arm records beneath each offering
   - a state-approved class-subject list, and school selection from it
   - migrate the `class_groups` consumers
4. Learner login by ID and admission number, plus bulk account provisioning with hashed, non-recoverable initial secrets.
5. Enforce separation of duties on definition and scheme publication. Wire up or remove `lesson_review_days` and `diary-entry`.
6. If the brief requires impersonation: POST-only, reasoned, audited, time-limited and read-only by default. Never copy KEMIS.
7. Load representative demo data, then run browser and device acceptance and a phone QR scan.
8. Summary tables or queued aggregates, then a load test.
9. Production gates and pilot from docs 34 and PRODUCTION_READINESS_REGISTER.
