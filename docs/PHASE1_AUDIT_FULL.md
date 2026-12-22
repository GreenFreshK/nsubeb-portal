# Phase 1 audit: full findings

Read-only audit, 17 December 2026. The only files written are this one and PHASE1_AUDIT_SUMMARY.md. No application code, migration or database row was changed during this audit. All dev-database access was SELECT only. The KEMIS database `u8` on shared port 3306 was not contacted.

**Brief not found.** `docs/NSUBEB_ARCHITECTURE_BRIEF.md` does not exist. It is not in `NSUBEB/`, `NSUBEB/docs`, `NSUBEB/portal/docs` or the user's Desktop, Downloads or Documents. This audit therefore uses the requirements in the Phase 1 instruction itself. Any requirement that exists only in the brief has not been checked.

**Earlier data change.** Before this audit, in the previous request in this session, the seven synthetic demo accounts had their passwords set. A synthetic `learner@example.invalid` user was also created and linked to learner record 182500. That is why the dev database shows 7 users.

---

## 1. Directory and stack

| Path | What it is |
|---|---|
| `C:\xampp\htdocs\NSUBEB\NSUBEB` (root) | Original KEMIS application, a commercial multi-school SaaS with marketers, Paystack billing and AI chat. `.env`: MySQL `127.0.0.1:3306`, database `u8`, the shared XAMPP service |
| `NSUBEB\portal` | Active NSUBEB application. Dedicated MariaDB 10.4.32 at `127.0.0.1:3387`, database `nsubebdev`, data directory `portal/storage/phase5-db`. The connection is hardcoded in `portal/config/database.php` |
| `NSUBEB\docs\subeb` | Phase 1 to 4 planning documents (01 to 18) |
| `NSUBEB\portal\docs\subeb` | Phase 5 to 14 documents, registers and handover |
| `C:\xampp\htdocs\NSUBEB\NSUBEB_` | A separate copy holding `backend/ frontend/ build/ upload/ index.php`, a deployed public folder. Not inspected further |
| `C:\xampp\htdocs\NSUBEB\files (3).zip`, `files (3_).zip` | Archives of KEMIS sources. Not extracted |

| Item | KEMIS | Portal |
|---|---|---|
| Laravel | v12.49.0 | v12.49.0 |
| PHP | 8.2.12 CLI (both); `composer.json` requires ^8.2 | same |
| Auth | Laravel Breeze v2.3.8, plus a separate `guardian` guard | Custom `App\Http\Account`, session auth only. Breeze present as a dev dependency |
| Permissions | No package. Hardcoded `users.designation` and `users.usertype` strings | No package. Own tables: roles, permissions, permission_role, assignments |
| PDF | barryvdh/laravel-dompdf v3.1.1 | same |
| Excel | maatwebsite/excel 3.1.67, phpspreadsheet 1.30.2 | same |
| Other | intervention/image 3.11.6, Paystack service, Groq AI API | intervention/image 3.11.6, phpoffice/phpword 1.4.0. `Http::preventStrayRequests()` |

The two `composer.json` files declare identical requirements.

---

## 2. Original KEMIS by feature

Paths are relative to `NSUBEB/`. KEMIS ships only 7 migrations: school_setups, users, jobs, cache, parent_schools, parent_students and guardians. Every other table is undocumented in code. Its schema can only be inferred from models, and the live KEMIS database was not inspected.

| Feature | Files | How it works and data model | Quality | Security and other problems |
|---|---|---|---|---|
| School setup | `Backend/SchoolSetup/SchoolSetupController.php`, `Models/SchoolSetup.php`, `Auth/RegisteredUserController.php` | Self-service school registration creates a SchoolSetup and an admin user. School rows carry marketer_id, unit_cost, available_units and used_units (billing) | Rewrite | Commercial billing fields. Public sign-up of schools |
| Sessions and terms | `RoutineSetup/SchoolSessionController.php`, `Models/SchoolSession.php`, `Models/Exam.php` | A per-school session row with three hardcoded term column sets (first/second/third term open, vacation, resumption, pstatus). "Terms" are global `exams` rows (exam_type_id 1, 2, 3) | Rewrite | Fixed three terms. Term identity is overloaded onto the exam type |
| Classes | `RoutineSetup/SchoolClassesController.php`, `Models/SchoolClass.php` | Per-school free-text class `name`, with teacher_id, school_fee, result_group and number_grading_system. There is no statewide level | Rewrite | No statewide class levels. Fees mixed in |
| Class arms | none | Not modelled. grep for arm, arms or class_arm in app and views found nothing. An arm can only be part of the class name | Missing | |
| Subjects | `Backend/Subject/SubjectController.php`, `Models/Subject.php` | Central list (name, is_major) managed by the super admin | Adapt the concept | |
| Subject-to-class and teacher assignment | `RoutineSetup/AssignSubjectController.php`, `Models/AssignSubject.php` | assign_subjects(class_id, subject_id, school_id, teacher_id, status). The class teacher is `school_classes.teacher_id` | Adapt the pattern | No approval step |
| Learner admission, single | `LearnerManagement/LearnerManagementController.php::store` (142 to 232) | Creates a `users` row with usertype STUDENT and an `assign_students` row (year_id, class_id). ID is `STU/{school}/{year}/{last user id + 1}`. PIN is `rand(10000,99999)`, stored as a bcrypt password and as `code = Crypt::encrypt(pin)` | Rewrite | Reversibly encrypted PINs that are later decrypted for display. Non-CSPRNG 5-digit PIN. Race-prone ID. `year_id` and `class_id` are only checked with `exists`, not for belonging to the school. Exception messages are shown to users |
| Learner admission, bulk | same controller, `bulkAdmitStore` (784 to 903) | A browser grid of rows, not an Excel upload. `lockForUpdate` is applied to the last student, then ID = last id + index. PINs go to the session for printing | Rewrite | Same PIN, ID and scoping issues |
| Learner login by ID | `Http/Requests/Auth/LoginRequest.php` | The login field is email, then phone (10 to 15 digits), otherwise `id_no`. Guardians are tried first on a separate guard. Rate limit is 5 per login and IP | Adapt the pattern (ID login) | Five-digit PINs are brute-forceable across IPs |
| PINs and passwords display | `LearnerPinController.php:236`, `StaffManagementController.php:34`, `Guardian/GuardianController.php:276`, `ParentManagement.php:213`, `views/backend/student_management/edit.blade.php:297`, `show.blade.php:823` | `Crypt::decrypt` of learner, staff (`plain_password`) and guardian codes for display | Do not copy | Effectively plaintext credentials |
| Class placement and promotion | `promoteStudent`, `massPromote` | Adds an `assign_students` row per session, so earlier rows remain as history | Adapt the history idea | `$studentId` is never checked against the school, so a learner from another school can be attached |
| Attendance | `LearnerAttendanceController.php`, `Models/LearnerAttendance.php` | One `times_present` integer per learner, class, session and term | Rewrite | No daily registers |
| CA and exam score entry | `Marks/StudentMarksController.php` (and the Unified, SixteenCA, Comment, Mock and AiMarksScan variants) | `student_marks` has test1 to test20, exam, marks, marks2 and marks3 per learner, subject and term. Store and update loop over `$request->student_id` | Rewrite | No range validation: any numeric value is cast to float, and only one `max:` rule exists in the file. No check that the staff member teaches the subject, or that the student, class or subject belongs to the school |
| Result calculation | `createOrUpdateStudentMarks`, plus each report controller | Float arithmetic. Cumulative: term 2 is (t1 + t2) / 2 and term 3 is (t1 + t2 + t3) / 3, hardcoded to exam_type_id 2 and 3, so a missing term counts as 0. Logic is duplicated across ClassResult, MidTerm, SixteenCA, Comment and MockExam controllers | Rewrite | Inconsistent totals risk, already noted in 08 RES |
| Result setup and grading | `ResultSetupController.php`, `ContinuousAssessmentController.php`, `GradeMarkController.php` | Per-school CA count (1 to 8), names and maximums, and grade bands (start_marks, end_marks, remarks) | Adapt the concepts | Not versioned, so changes rewrite past results |
| Result publication | `PublishResults/PublishResultController.php` | Sets `pstatus` = 1 and deducts paid `available_units` | Rewrite | Publication is gated by payment (Paystack). No approval step |
| Report cards | `views/backend/report/class_marksheet/{one…eight}_ca_class_print.blade.php`, `StudentResultController.php` | One template per CA count, rendered by dompdf. Learners can check their own result once pstatus is set | Adapt the layouts | |
| Broadsheets and marksheets | `Report/BroadSheetController.php`, `views/backend/report/broadsheet/` | Per-class broadsheet | Adapt the layout | |
| Bulk printing | `IdCardController::printBulkFront/Back`, class marksheet prints | dompdf multi-page | Adapt | |
| ID cards | `LearnerManagement/IdCardController.php`, `views/backend/id_cards` | Printable cards. grep for qr in the controller and views found nothing | Rewrite (no verification) | |
| Cumulative results | Built into marks2 and marks3 and the session views | See result calculation | Rewrite | |
| CBT, formal | `E_Exams/E_ExamController.php`, `QuizController.php`, `QuestionController.php`, `Models/Quiz`, `Question`, `Answer`, `AssignQuiz`, `Result`, `views/backend/exam/cbt_exam.blade.php` | Quiz with questions and answers (`is_correct`). Assigned to class, session and subject | Rewrite | **Answer key sent to the browser**: `cbt_exam.blade.php:971 const QS = @json($quizQuestions)`, where the questions were loaded `with('answers')` including `is_correct`. **Timer is client-side only** (`QTIME`). **`postQuiz` does no eligibility check**: any signed-in user can submit any quizId, with no deadline, and `Result::updateOrCreate` allows resubmission. `Quiz::assignExam($request->all())` takes `school_id` from the request |
| CBT practice | None found as a separate mode. `QuestionBankController` stores uploaded past-question files | Missing | | |
| Dashboards | `views/backend/dashboard.blade.php` plus `partials/*-dashboard` | Switches on designation and usertype strings | Rewrite | Checks `'Headteacher'` while the middleware uses `'Head Teacher'`, so the role names are inconsistent |
| Authorisation | `Http/Middleware/AdminMiddleware.php`, `StaffMiddleware.php`, `KemisProtectMiddleware.php` | Hardcoded designation arrays (Proprietor, Head Teacher, Principal, ICT Staff, kemisMaster). Scoping is by `Auth::user()->school_id` in each query | Rewrite | `User::$fillable` includes designation, usertype, school_id and status |
| Impersonation | `ImpersonationController.php`, `ImpersonationMiddleware.php`, routes `super-admin/impersonate/*` | A GET request logs in as the school's first active admin with `Auth::login`. Session flags hold the original user | Do not copy | GET (CSRF-able) state change, no audit record, no session regeneration, no reason, no time limit, full write access apart from a small route blocklist |
| External processors | `Chat/KemisChatController.php`, `Marks/AiMarksScanController.php` (Groq API), `Services/PaystackService.php` | School data is sent to the Groq API. Paystack handles billing | Exclude | External personal-data processing |

**SQL injection.** A grep for raw SQL that interpolates variables found only `MidTermReportController.php:396` (`test{$i}`, a loop integer). No user-controlled raw SQL was found. Grep is not proof of absence.

**KEMIS test suite.** Run with `php vendor/bin/phpunit --do-not-cache-result`, in-memory SQLite set by `phpunit.xml`. There is no `.env.testing` and no OS database variables. Result: **25 tests, 6 assertions, 19 errors, 1 failure, 5 passed.** The errors arise because Breeze's stock tests insert `users.name`, which the customised KEMIS users table does not have. Failed: `RegistrationTest::test_new_users_can_register`. Passed: login screen render, application returns success, unit true-is-true, reset link screen render, registration screen render. Errored: the remaining Authentication, EmailVerification, PasswordConfirmation, PasswordReset, PasswordUpdate and Profile tests.

---

## 3. Current NSUBEB portal

### 3a. Tables (dev database `nsubebdev`, row counts by `count(*)` on 17 December 2026)

Format: `| table | rows | columns | foreign keys |`

| appointments | 32 | id, person_id, unit_id, officer, starts, ends, reason, current, category, designation, work, appointment, employment, group_id, appointed, expires, snapshot | appointment->catalog, category->catalog, designation->catalog, employment->catalog, group_id->catalog, officer->users, person_id->people, unit_id->units, work->catalog |
| assets | 0 | id, item_id, serial, store_id, unit_id, state, created_at, updated_at | item_id->inventory_items, store_id->stores, unit_id->units |
| assignments | 7 | id, user_id, role_id, unit_id, revoked_at, created_at, updated_at | role_id->roles, unit_id->units, user_id->users |
| attendance_corrections | 0 | id, register_id, person_id, old_status, new_status, reason, requested_by, decided_by, state, pending, created_at, updated_at | decided_by->users, new_status->catalog, old_status->catalog, person_id->people, register_id->attendance_registers, requested_by->users |
| attendance_marks | 0 | register_id, person_id, status, note, source | person_id->people, register_id->attendance_registers, status->catalog |
| attendance_registers | 0 | id, kind, unit_id, class_id, class_key, day, submitted_by, created_at, updated_at | class_id->class_groups, submitted_by->users, unit_id->units |
| audit_events | 16499 | id, actor_id, action, details, created_at | actor_id->users |
| behaviour_ratings | 0 | sheet_id, person_id, behaviour, rating | behaviour->catalog, person_id->people, sheet_id->result_sheets |
| calendar_closures | 0 | id, unit_id, name, starts, ends, active, officer, created_at, updated_at | officer->users, unit_id->units |
| card_checks | 0 | id, card_id, result, user_id, client, created_at | card_id->id_cards, user_id->users |
| catalog | 114 | id, type, code, name, parent_id, position, active, eligible, days, starts, ends, format, mandatory, review_role, approval_role, receipt_role, document_id, applies_to, confidential, target_id, scope_id, section, help, choices, max_length | approval_role->roles, document_id->catalog, parent_id->catalog, receipt_role->roles, review_role->roles, scope_id->units, target_id->catalog |
| cbt_attempts | 0 | id, test_id, person_id, attempt, started_at, deadline, submitted_at, order, answers, score, maximum | person_id->people, test_id->cbt_tests |
| cbt_tests | 0 | id, class_id, term_id, subject, title, opens_at, closes_at, minutes, questions, component, state, author, created_at, updated_at | author->users, class_id->class_groups, subject->catalog, term_id->catalog |
| classifications | 8 | id, code, name, created_at, updated_at, active, position |  |
| class_groups | 2 | id, unit_id, session, level, name | level->catalog, session->catalog, unit_id->units |
| class_subjects | 2 | class_id, subject | class_id->class_groups, subject->catalog |
| courses | 0 | id, unit_id, subject, level, title, summary, state, author, approved_by, created_at, updated_at | approved_by->users, author->users, level->catalog, subject->catalog, unit_id->units |
| course_assignments | 0 | id, course_id, class_id, title, instructions, due, maximum, officer, created_at, updated_at | class_id->class_groups, course_id->courses, officer->users |
| course_classes | 0 | course_id, class_id, officer, test_id, created_at | class_id->class_groups, course_id->courses, officer->users, test_id->cbt_tests |
| course_lessons | 0 | id, course_id, position, title, body, library_item_id, created_at, updated_at | course_id->courses, library_item_id->library_items |
| definitions | 0 | id, family, code, unit_id, version, title, body, state, effective, officer, publisher, created_at, updated_at | officer->users, publisher->users, unit_id->units |
| definition_versions | 0 | id, field_id, officer, definition, created_at, updated_at | field_id->catalog, officer->users |
| diary_entries | 0 | id, unit_id, class_id, subject, day, period, scheme_week_id, lesson_note_id, delivery, progress, unfinished, remarks, supervisor_comment, reviewer, reviewed_at, author, created_at, updated_at | author->users, class_id->class_groups, delivery->catalog, lesson_note_id->lesson_notes, reviewer->users, scheme_week_id->scheme_weeks, subject->catalog, unit_id->units |
| employment_categories | 7 | id, code, name, created_at, updated_at |  |
| enrolments | 16148 | id, person_id, unit_id, officer, starts, ends, reason, current, enrolment, admission, closed_on | enrolment->catalog, officer->users, person_id->people, unit_id->units |
| external_references | 0 | id, person_id, issuer, reference | issuer->catalog, person_id->people |
| findings | 0 | id, inspection_id, unit_id, severity, finding, recommendation, responsible, due, state, created_at, updated_at | inspection_id->inspections, responsible->users, severity->catalog, unit_id->units |
| finding_updates | 0 | id, finding_id, state, note, officer, created_at | finding_id->findings, officer->users |
| guardians | 1 | id, unit_id, name, phone | unit_id->units |
| guardian_links | 2 | guardian_id, person_id, relationship, primary_contact | guardian_id->guardians, person_id->people, relationship->catalog |
| id_cards | 0 | id, number, person_id, unit_id, definition_id, handle_hash, handle, snapshot, photo_id, issued_by, valid_until, state, current, revoked_by, revoked_at, reason, replaced_by, created_at, updated_at | definition_id->definitions, issued_by->users, person_id->people, reason->catalog, replaced_by->id_cards, revoked_by->users, unit_id->units |
| import_batches | 11 | id, user_id, kind, payload, count, completed, created_at, updated_at, state, progress, failures, message, expires_at, attempts | user_id->users |
| inbox | 0 | id, version_id, unit_id, event_key, body, available | unit_id->units, version_id->print_versions |
| inspections | 0 | id, unit_id, type, checklist_id, inspector, scheduled_by, reviewer, planned_on, state, summary, context, score, maximum, submitted_at, reviewed_at, created_at, updated_at | checklist_id->definitions, inspector->users, reviewer->users, scheduled_by->users, type->catalog, unit_id->units |
| inspection_evidence | 0 | id, inspection_id, name, mime, size, officer, created_at, updated_at | inspection_id->inspections, officer->users |
| inspection_responses | 0 | inspection_id, item, value, comment | inspection_id->inspections |
| inventory_items | 0 | id, code, name, category, measure, serialised, reorder_level, active, created_at, updated_at | category->catalog, measure->catalog |
| issued_forms | 0 | id, version_id, unit_id, officer, body, created_at, updated_at | officer->users, unit_id->units, version_id->print_versions |
| lesson_files | 0 | id, lesson_note_id, name, mime, size, officer, created_at, updated_at | lesson_note_id->lesson_notes, officer->users |
| lesson_notes | 0 | id, unit_id, class_id, subject, term_id, week, scheme_week_id, teacher, author, topic, objectives, previous_knowledge, materials, method, presentation, activities, evaluation, conclusion, assignment, extra, state, version, reviewer, submitted_at, reviewed_at, created_at, updated_at | author->users, class_id->class_groups, reviewer->users, scheme_week_id->scheme_weeks, subject->catalog, teacher->people, term_id->catalog, unit_id->units |
| lesson_progress | 0 | person_id, lesson_id, opened_at, completed_at | lesson_id->course_lessons, person_id->people |
| lesson_versions | 0 | id, lesson_note_id, version, content, outcome, comment, reviewer, submitted_at, reviewed_at | lesson_note_id->lesson_notes, reviewer->users |
| lgas | 13 | id, code, name, created_at, updated_at |  |
| library_access | 0 | id, item_id, user_id, action, created_at | item_id->library_items, user_id->users |
| library_items | 0 | id, unit_id, category, subject, level, title, creator, description, format, body, file_id, mime, size, audience, licence, licence_expires, state, author, approved_by, created_at, updated_at | approved_by->users, author->users, category->catalog, level->catalog, subject->catalog, unit_id->units |
| migrations | 21 | id, migration, batch |  |
| movements | 16 | id, person_id, source, destination, requested_by, reason, effective, stage, pending, policy, created_at, updated_at | destination->units, person_id->people, reason->catalog, requested_by->users, source->units |
| muted_events | 0 | user_id, event | user_id->users |
| org_edges | 7 | parent, child, active |  |
| password_reset_tokens | 0 | email, token, created_at |  |
| people | 16178 | id, kind, identifier, user_id, official, first_name, middle_name, surname, phone, email, address, origin, emergency, previous_school, birth, gender, extra, created_at, updated_at, archived_at | gender->catalog, user_id->users |
| permissions | 79 | id, code, name, created_at, updated_at |  |
| permission_role | 296 | role_id, permission_id | permission_id->permissions, role_id->roles |
| placements | 2 | id, person_id, unit_id, officer, starts, ends, reason, current, class_id, enrolment_id, progression, definition | class_id->class_groups, enrolment_id->enrolments, officer->users, person_id->people, progression->catalog, unit_id->units |
| planned_moves | 1 | id, unit_id, parent_id, previous, officer, approver, effective, reason, state, pending, created_at, updated_at | approver->users, officer->users, parent_id->units, previous->units, unit_id->units |
| postings | 34 | id, person_id, unit_id, officer, starts, ends, reason, current, posting | officer->users, person_id->people, posting->catalog, unit_id->units |
| print_versions | 0 | id, code, title, unit_id, category, body, event, role_id, delay, state, officer, created_at, updated_at, layout | category->catalog, officer->users, role_id->roles, unit_id->units |
| private_images | 0 | id, unit_id, user_id, created_at, updated_at | unit_id->units, user_id->users |
| qualifications | 0 | id, person_id, award, institution, course, year, verified, verified_by, verified_at | award->catalog, person_id->people, verified_by->users |
| questions | 0 | id, unit_id, subject, level, body, options, answer, marks, active, author, created_at, updated_at | author->users, level->catalog, subject->catalog, unit_id->units |
| registry_changes | 0 | id, person_id, unit_id, officer, effective, event, reason, snapshot, created_at, updated_at | officer->users, person_id->people, unit_id->units |
| registry_files | 2 | id, person_id, unit_id, document, created_at, updated_at, qualification_id, appointment_id, movement_id | appointment_id->appointments, document->catalog, movement_id->movements, person_id->people, qualification_id->qualifications, unit_id->units |
| registry_views | 0 | id, unit_id, kind, title, widgets, columns, chart, period, presentation | unit_id->units |
| report_presets | 0 | id, user_id, kind, name, filters | user_id->users |
| requisitions | 0 | id, unit_id, store_id, state, purpose, requested_by, approved_by, issued_by, received_by, created_at, updated_at | approved_by->users, issued_by->users, received_by->users, requested_by->users, store_id->stores, unit_id->units |
| requisition_lines | 0 | id, requisition_id, item_id, quantity, approved, issued, serials | item_id->inventory_items, requisition_id->requisitions |
| result_comments | 0 | sheet_id, person_id, kind, body, officer, created_at, updated_at | officer->users, person_id->people, sheet_id->result_sheets |
| result_revisions | 0 | id, sheet_id, person_id, subject, component, old_score, new_score, old_absent, new_absent, reason, officer, created_at | officer->users, person_id->people, sheet_id->result_sheets, subject->catalog |
| result_sheets | 0 | id, class_id, term_id, scheme_id, state, submitted_by, approved_by, released_at, created_at, updated_at | approved_by->users, class_id->class_groups, scheme_id->definitions, submitted_by->users, term_id->catalog |
| roles | 12 | id, code, name, created_at, updated_at, active, position |  |
| schemes | 0 | id, unit_id, level, subject, term_id, parent_id, title, state, officer, created_at, updated_at | level->catalog, officer->users, parent_id->schemes, subject->catalog, term_id->catalog, unit_id->units |
| scheme_weeks | 0 | id, scheme_id, week, topic, subtopics, objectives, reference, periods | scheme_id->schemes |
| school_changes | 0 | id, unit_id, classification_id, operation, changed | classification_id->classifications, operation->catalog, unit_id->units |
| school_levels | 0 | unit_id, education | education->catalog, unit_id->units |
| school_profiles | 0 | unit_id, ownership, operation, ward, community, address, head, phone, email, registration, latitude, longitude, established, extra | community->catalog, operation->catalog, ownership->catalog, unit_id->units, ward->catalog |
| scope_rules | 0 | id, unit_id, policy, amount, locked, effective, officer, created_at, updated_at | officer->users, unit_id->units |
| scores | 0 | id, sheet_id, person_id, subject, component, score, absent, source, entered_by, created_at, updated_at | entered_by->users, person_id->people, sheet_id->result_sheets, subject->catalog |
| secondary_postings | 0 | id, person_id, unit_id, posting, officer, starts, ends, reason | officer->users, person_id->people, posting->catalog, unit_id->units |
| staff_leave | 0 | id, person_id, unit_id, leave_type, starts, ends, reason, state, requested_by, decided_by, created_at, updated_at | decided_by->users, leave_type->catalog, person_id->people, requested_by->users, unit_id->units |
| stock_moves | 0 | id, store_id, item_id, quantity, kind, reference, reason, note, asset_id, officer, created_at | asset_id->assets, item_id->inventory_items, officer->users, reason->catalog, store_id->stores |
| stock_transfers | 0 | id, from_store, to_store, state, lines, sent_by, received_by, created_at, updated_at | from_store->stores, received_by->users, sent_by->users, to_store->stores |
| stores | 0 | id, unit_id, name, active, created_at, updated_at | unit_id->units |
| submissions | 0 | id, assignment_id, person_id, body, score, feedback, marked_by, marked_at, created_at, updated_at | assignment_id->course_assignments, marked_by->users, person_id->people |
| teaching | 2 | id, class_id, person_id, subject, slot, ended | class_id->class_groups, person_id->people, subject->catalog |
| units | 11 | id, code, name, kind, parent_id, lga_id, classification_id, active, created_at, updated_at, subtype_id, responsibility, position | classification_id->classifications, lga_id->lgas, parent_id->units, subtype_id->catalog |
| unit_history | 29 | id, unit_id, parent_id, officer, name, effective, reason, details | officer->users, parent_id->units, unit_id->units |
| users | 7 | id, name, email, password, remember_token, active, created_at, updated_at |  |
| web_entries | 1 | id, unit_id, type, slug, state, sequence, live, lock_version, created_at, updated_at | unit_id->units |
| web_links | 0 | revision_id, media_id, position | media_id->web_media, revision_id->web_revisions |
| web_media | 0 | id, unit_id, author_id, key, kind, alt, caption, rights, created_at, updated_at | author_id->users, unit_id->units |
| web_revisions | 1 | id, entry_id, number, author_id, lga_id, title, summary, body, category, options, featured, publish_at, created_at, updated_at | author_id->users, entry_id->web_entries, lga_id->lgas |
| workflow_steps | 0 | id, subject, subject_id, from_stage, to_stage, comment, snapshot, officer, created_at | officer->users |

Note on volume: people 16178 and enrolments 16148 are mostly synthetic benchmark and race fixtures from Phase 5. There are only 2 class_groups and 2 placements, so almost all learners have no class. Every Phase 6 to 13 table is empty: definitions, id_cards, attendance, results, CBT, curriculum, learning, store and inspection. The users table holds 7 synthetic accounts.

### 3b. Organisations and how a user is tied to one
- `units(code, name, kind enum[hq, department, unit, lgea, school], parent_id → units, lga_id, classification_id, subtype_id → catalog, active, responsibility, position)` forms one tree. There are 11 units in dev: HQ, a demo department and planning unit, two LGEAs (DEV-A, DEV-B) and schools A1, A2 and B1.
- `org_edges(parent, child)` restricts which kinds may nest. `unit_history` records name and parent history. `planned_moves` handles two-officer scheduled re-parenting.
- A user has no unit column. They are tied to units only through `assignments(user_id, role_id, unit_id, revoked_at)`, and can hold several.
- A staff member or learner may link to a login through `people.user_id` (unique).

### 3c. Roles and permissions
- The tables are roles (12), permissions (79), permission_role (296) and assignments (7).
- Checks use a permission code, via `App\Registry::units($user, $code)`. This is a recursive CTE that unions every unit where the user holds an active role carrying the permission, plus all active descendants.
- Grants are edited at /access (`Directory::change` and `Registry::access`, which need access-manage at HQ).
- Hardcoded role names:
  - `Registry::access` refuses to change the `platform-super-administrator` role and refuses granting `access-manage`, deliberately.
  - `Ops::RIGHTS` and `EducationSeeder` name roles only as one-time seeding defaults.
  - Other `'learner'` and `'teacher'` literals are person kinds or comment kinds, not authorisation.
- No route is authorised by role name.

### 3d. Impersonation
- None in the portal. grep for impersonat, loginAs, loginUsingId and Auth::login( in app and routes found no matches.

### 3e. Server-side jurisdiction
- **Unit pages.** `Directory::show` does `$this->registry->units($user)->where('id',$id)->firstOrFail()`, so an out-of-scope unit id returns 404.
- **Registry records.** `EducationAdmin::index` and `listing` build every staff, learner and school query from `Education::people` or `units`, which are restricted to `h.unit_id IN Registry::units(...)`. Single-record pages use the same scoped query with `firstOrFail`.
- **Writes and modules.** These call `Education::allow` or `Ops::allow` (`abort_unless(units($right)->where(id)->exists(), 403)`). The Phase 6 to 13 modules resolve the owning unit from the record itself, not from the request.
- **Teacher data.** `Ops::classAllowed` adds the teaching-assignment predicate.
- **Tests.** FoundationTest has 20 forbidden or not-found assertions, RegistryTest 11, PhaseBTest 7 and PhaseCTest 4. CardsTest, AttendanceTest, ResultsTest, CurriculumTest, LearningTest, StoreTest, InspectionTest and IntelligenceTest each include a cross-unit denial.
- **Verdict.** Changing an id in the URL does not expose another LGEA's records. This is based on reading the code and the recorded tests.

### 3f. Class levels, school classes and arms
- **Levels.** `catalog` type `level` rows are statewide, for example "Primary 1" to "Primary 6", "Junior secondary 1" to "3" and "Early childhood 1". Each has a parent `education` row. They are seeded by `EducationSeeder` and managed in Configuration Centre (references.manage).
- **School classes.** `class_groups(unit_id, session → catalog, level → catalog, name)` is unique on (unit_id, session, name). Each school creates its own rows per session through `EducationAdmin` action `class` with academic.manage. Each row references the statewide level.
- **Arms.** There is no arm record. An arm such as "Primary 1A" exists only in `class_groups.name`. There is no separate offering-of-level record with arms beneath it.
- **Levels not enforced.** `school_levels(unit_id, education)` is stored by the school profile action but is not checked when a class is created. A school can create a class at any active level.

### 3g. Subjects
- **Central catalogue.** Subjects are `catalog` type `subject`, optionally under `subject_group`, managed at HQ.
- **Per-class subjects.** `class_subjects(class_id, subject)` is inserted directly by a school officer with academic.manage, through action `offer` or as a side effect of a `teaching` assignment.
- **No approval and no validation.** There is no approval or state-level class-subject list, and no check of subject against level.

### 3h. Learners, enrolments and placements
- **People.** `people(identifier unique 'L-'+ULID, kind, user_id unique, names, birth, gender, extra json, archived_at)`. The permanent ID is generated in `Education::register`.
- **Enrolments.** `enrolments(person_id, unit_id, starts, ends, current nullable-unique, admission, enrolment status, closed_on)`. Admission is unique per unit.
- **Placements.** `placements(person_id, class_id, enrolment_id, starts, ends, current, progression, definition json)`.
- **History preserved.** `Education::history` closes the current row (`current=null`, `ends=new start`) and inserts a new one. It never overwrites. The unique `(person_id, current)` allows one current row. `registry_changes` records status changes. Dated reports reconstruct history (`History::at`).

### 3i. Statistics
- **Computed live.** Registry dashboards (`EducationAdmin::index` `$stats`, `RegistryReports`) and `App\Intelligence::measure` run live aggregate queries over people, postings, enrolments, placements and module tables at request time. No stored totals table exists. `registry_views` stores layout only.
- **Scale limits.** Intelligence register completeness is capped at 200 schools and performance at 300 released sheets per view. Per-school loops are a scale risk.

### 3j. Module state
Evidence: code read plus the recorded full suite at `portal/storage/d-final.txt` (see section 4).

| Module | Code | State |
|---|---|---|
| Schemes of work, lesson notes, e-diary | `app/Curriculum.php`, `app/Lessons.php`, migration `000004` | Implemented. CurriculumTest passes. No dev data |
| Attendance | `app/Attendance.php`, migration `000002` | Implemented, daily registers. AttendanceTest passes. No dev data |
| Results and report cards | `app/Results.php`, `views/operations/result-card*.blade.php` | Implemented, frozen scheme, integer-tenths calculator. ResultsTest passes. No dev data |
| CBT | `app/Cbt.php` | Implemented, server-side key and deadline. Single-answer multiple choice only. No separate practice mode |
| ID cards and QR | `app/Cards.php`, `app/Qr.php` | Implemented. CardsTest passes. Never scanned by a phone |
| E-library, e-learning | `app/ELibrary.php`, `app/ELearning.php` | Implemented. LearningTest passes |
| Inventory | `app/Store.php` | Implemented. StoreTest passes |
| Inspection | `app/Inspection.php` | Implemented. InspectionTest passes |
| Intelligence | `app/Intelligence.php` | Implemented. IntelligenceTest passes |
| Public website and CMS | `routes/website.php`, `app/Http/Website*.php`, `app/Publishing.php` | Implemented in Phase 4. WebsiteTest passes. Dev has 1 entry and 1 revision |
| Learner and staff registry, bulk Excel | `app/Education.php`, `app/Http/EducationAdmin.php`, `app/Http/Sheets.php`, `app/ImportQueue.php` | Implemented. Registry, PhaseB and PhaseC tests pass. An HTTP preview of a 5-row learner workbook succeeded earlier today |
| Learner login | `app/Http/Account.php::login` | **Email only.** No login by registry ID or admission number. Learner accounts can be created only one at a time by HQ (`EducationAdmin` action `account` needs access-manage at root), need an email and start inactive |

All Phase 6 to 13 modules key on the shared structures: `class_groups`, catalog `level`, `subject` and `term`, `placements`, `postings` and `units`. A redesign of classes and arms will therefore affect attendance, results, CBT, curriculum, e-learning and intelligence.

### 3k. Migration tool false-success defect
- **Still present.** `portal/tools/phase5b-db.php` line 44 reads `exit(Illuminate\Support\Facades\Artisan::call('migrate',['--no-interaction'=>true]));`.
- **Observed today.** During the Phase 8 migration the exception was printed but the process exited 0.
- **Not yet explained.** The mechanism, Artisan::call returning 0 after the console handler renders the exception, was not proven. The behaviour was observed and the code is unchanged.
- **Workaround.** Documented in HANDOVER_CURRENT.md: always run `php artisan migrate:status` afterwards.

---

## 4. Test baseline

- **Portal suite not run in this phase.** `portal/phpunit.xml` sets only APP_ENV, SESSION_DRIVER and CACHE_STORE. `portal/config/database.php` hardcodes `127.0.0.1:3387/nsubebdev`. There is no `.env.testing`, and each test's `setUp` refuses to run unless the database is `nsubebdev` with the Phase 5 data directory. The suite therefore runs against the dev database, inside per-test transactions that are rolled back. There is no isolated testing database, so under the Phase 1 rule the suite must not run.
- **Last recorded run.** `portal/storage/d-final.txt`, written today at 16:41: **OK, 61 tests, 1757 assertions, 0 failures, 0 errors**, in 1 min 11 s. A find for files newer than that output, across app, tests, routes, resources, config, database and bootstrap, returned nothing. That result therefore describes the current code, but it was not re-run during this audit.
- **Test methods.** The 61 methods are: FoundationTest, WebsiteTest, RegistryTest, PhaseBTest and PhaseCTest (46 original), plus Cards 3, Attendance 2, Results 3, Curriculum 1, Learning 2, Store 2, Inspection 1 and Intelligence 1.
- **KEMIS suite.** Run on in-memory SQLite: 25 tests, 6 assertions, 19 errors, 1 failure, 5 passed. Details are in section 2.

---

## 5. Documentation claims checked against code

**Read:** AGENTS.md, CLAUDE.md, docs/subeb/HANDOVER_CURRENT.md, DELIVERY_CHECKPOINT.md, CONFIGURATION_REGISTER.md, PRODUCTION_READINESS_REGISTER.md, 08, 29 and 33. Supported claims include the module existence, the test counts, the migrations having run, empty-table backups, server-side scoping, frozen versions and the CBT key kept off the client.

**Claims not supported, or overstated:**
1. **Policy with no effect.** CONFIGURATION_REGISTER lists "lesson review days" as a module control. `lesson_review_days` is defined in `Ops::POLICIES` but is never read anywhere in app.
2. **Diary workflow role not enforced.** CONFIGURATION_REGISTER lists workflow roles for `diary-entry`. Configuration Centre accepts the code, but `Ops::workflow('diary-entry')` is never called. Diary review checks only lesson.review and a different officer.
3. **"Approvals always need a different officer"** (HANDOVER_CURRENT and 33) is overstated. `Ops::transition` lets the drafting officer publish their own card design, assessment scheme or inspection checklist, and `Curriculum::save` publish lets the author publish their own scheme of work. The separation does hold for results, lesson notes, courses, library items, requisitions, inspections, corrections and leave.
4. **"Every route except /verify requires an authenticated, active session"** (HANDOVER_CURRENT) is true for `routes/operations.php` only. The public website, login, password reset, `/theme.css`, `/media/{key}` and the sitemap are public by design.
5. **"Complete" means automated tests only.** "Phases 6 to 13 implemented and pass their automated tests" is accurate, but nothing has had browser or device verification, and the dev database holds no operational data. Docs 33 and HANDOVER do say so.
6. **Learners reaching modules.** 33 says learners reach their card, results, tests and courses from the hub. That is true for a linked learner account, but learner accounts need HQ access-manage, an email and manual activation. There is no bulk learner account creation and no ID login. The docs do not state this limit.
7. **Inconsistent row in 08.** Row 3 still says "Scheduled restructuring absent", but `planned_moves` and `app/PlannedMove.php` exist from Phase 5C.
8. **Stale AGENTS line.** The original AGENTS.md line "Phase 6 requires separate approval" still stands, with an appended note recording the owner's authorisation. This is consistent but needs care when reading.
9. **Requirements source.** No document references `NSUBEB_ARCHITECTURE_BRIEF.md`. The Phase 6 to 14 work was built from `docs/subeb/09_UPDATED_FUNCTIONAL_REQUIREMENTS.md` because the earlier master handover file was also missing.
