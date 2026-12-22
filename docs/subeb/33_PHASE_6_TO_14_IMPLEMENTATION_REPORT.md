# Phases 6 to 14 implementation report

Local implementation on synthetic data, 17 December 2026. Functional acceptance by stakeholders and production readiness are separate decisions and both remain open. Evidence is in DELIVERY_CHECKPOINT.md and the test files named below.

## Phase numbering

The owner's handover of 17 December 2026 numbers the remaining work as Phases 6 to 14. This differs from the Phase 1 roadmap in 06. The table maps each phase to the functional requirements in `../docs/subeb/09_UPDATED_FUNCTIONAL_REQUIREMENTS.md`.

| Phase | Module | Requirement | Main code | Test |
|---|---|---|---|---|
| 6 | Digital identity cards and secure QR verification | R09, R10 | app/Cards.php, app/Qr.php | tests/CardsTest.php |
| 7 | Staff and learner attendance | R14, R15 | app/Attendance.php | tests/AttendanceTest.php |
| 8 | Online results and assessments, question bank and CBT | R04 | app/Results.php, app/Cbt.php | tests/ResultsTest.php |
| 9 | Schemes of work, lesson notes and e-diary | R13, R12, R07 | app/Curriculum.php, app/Lessons.php | tests/CurriculumTest.php |
| 10 | E-library and e-learning | R06, R08 | app/ELibrary.php, app/ELearning.php | tests/LearningTest.php |
| 11 | Store and inventory | R05 | app/Store.php | tests/StoreTest.php |
| 12 | School inspection and supervision | R11 | app/Inspection.php | tests/InspectionTest.php |
| 13 | Statewide educational intelligence | R16 | app/Intelligence.php | tests/IntelligenceTest.php |
| 14 | Integration, testing, pilot and deployment preparation | OPS | app/Http/OperationsHub.php, tools/operations-due.php, docs 33 to 35 | Full suite |

All routes are in `routes/operations.php`. They require an authenticated active session, except the throttled public card verification route. The Operations hub at /operations lists only the modules the signed-in user holds rights for.

## Shared foundation

- `app/Ops.php` holds the module rights and their default roles, the module policies, versioned definitions, workflow history, class-assignment checks, the learner roster and the shared Excel and PDF export.
- The `definitions` table stores versioned card designs, assessment schemes and inspection checklists. They move from draft to published, then to superseded or archived. Every operational record that depends on one stores the version id. Later edits therefore never change issued cards, opened result sheets or scheduled inspections.
- The `workflow_steps` table is an append-only history for results, lesson notes, schemes, courses, library items, requisitions, transfers, inspections, attendance corrections and leave.
- Approval and review always need a different officer from the one who submitted. Configuration Centre `workflow` entries can also require a specific role. The codes are listed in `Ops::WORKFLOWS`.
- Notifications are in-app only, through the existing templates and notices module. The new events are results.released, lesson.returned, lesson.approved, course.approved, requisition.decided, store.low_stock, inspection.scheduled and inspection.action_due.
- Teacher access to personal data needs both the organisational right and an active teaching assignment for the class. The `classes.all` right replaces the assignment for heads and administrators.

## Phase 6: identity cards

- **Designs:** versioned card designs per unit cover the holder type, number prefix, validity, ordered allowlisted fields, photo document type, colours and text.
- **Issuing:** single and bulk issue, with a bulk limit set by a scoped policy. Only current, active records can get a card, and only one active card per person is allowed.
- **Printing and digital card:** a CR80 PDF with front and back, and a digital "my card" view.
- **Replacement and revocation:** replacement and revocation need a configured reason. Replacement keeps the person ID and invalidates the old handle.
- **Verification:** each card has a 128-bit random handle. The database stores its hash for lookup and an encrypted copy for reprints. The public page shows only the status, card number, holder type, validity and optional initials. Signed-in officers with card rights see the full card. Every check is logged.
- **QR encoder:** written in-house in `app/Qr.php`, so no package was added. It is verified against published reference values and by a decode round trip. A phone-camera scan is still to be done.

## Phase 7: attendance

- **Registers:** daily learner registers per class and a daily staff register per school. Uniqueness is enforced in the database, so concurrent saves produce one register.
- **Configurable values:** statuses and their "counts as attended" flag are set in Configuration Centre. Working weekdays and the edit window are scoped policies. Closures recorded at any unit apply to every unit below it.
- **Calendar rules:** future dates, days outside a dated term, non-working weekdays and closures are refused.
- **Edits and corrections:** edits inside the window keep the earlier marks in history. After the window, a correction needs approval by a different officer.
- **Staff leave:** leave is requested and approved by a different officer. Approved leave excludes the person from the register.
- **QR input:** scanned card URLs or registry IDs mark holders present. Revoked and expired cards are refused. No scanner hardware is required.
- **Reports:** weekly, monthly, term, session and custom reports by class, school or child unit, with Excel and PDF. Missing registers are counted separately from absences, and the outstanding registers are listed.

## Phase 8: results and CBT

- **Assessment schemes:** versioned definitions with 1 to 12 components, grade bands, a pass mark, a behaviour scale and an optional education-level restriction. Each class and term sheet freezes the scheme version it opened with.
- **Calculator:** one integer-tenths calculator, `Results::compute`, serves the screen, report cards, broadsheets, Excel, PDF, the session report, the learner view and intelligence.
  - Recorded zeros count. ABS is flagged and counts as zero. A missing component makes the subject incomplete.
  - Ties are ranked 1, 1, 3. Means and averages are rounded half up.
- **Entry:** teachers enter scores for their assigned subjects on screen or with an Excel template. Behaviour ratings, teacher comments and head comments are also recorded.
- **Workflow:** sheets go from draft to submitted, then approved or returned, then released. The approver must differ from the submitter, and a configured role can be required. After approval, any change is a reasoned revision. A revision to a released sheet withdraws the release until it is released again.
- **Learner view:** learners see only their own released results.
- **Question bank and CBT:** questions are scoped by unit. Tests freeze copies of their questions and shuffle them. Timing and the answer key stay on the server, with a one-minute grace period. An attempt limit is set by policy. Scaled scores post to a sheet component while the sheet is a draft.

## Phase 9: schemes of work, lesson notes and diary

- **Schemes of work:** central schemes are organised by level, subject, term and week, with topics, subtopics, objectives, curriculum references and periods. A school can adapt a scheme into a local version, which then applies to that school only.
- **Lesson notes:**
  - Notes are prefilled from the scheme week and include every R12 field.
  - Extra fields can be configured as `lesson_field` in Configuration Centre.
  - Up to five attachments are allowed, and their content is checked against the file type.
  - Notes go from draft to submitted, then approved or returned. Every submitted version is retained with its outcome, comment and review dates.
- **Diary:** each entry records date, period, delivery status, progress, unfinished topics and remarks. It links to the scheme week and lesson note, and supervisors can add comments.
- **Coverage report:** shows planned scheme weeks to date against delivered diary weeks, plus note submission counts, by school or child unit.

## Phase 10: e-library and e-learning

- **E-library:** items can be text, PDF, audio or video.
  - Each item has a category, subject, level, audience (staff, learner or all), and a licence that is either read-only or downloadable, with an optional end date.
  - A different library officer must publish each item.
  - Every request rechecks the item's state, audience, scope, licence and expiry, so old links stop working.
  - Read-only items have no download route. Media streams with range support. Reads, downloads and denials are logged.
- **E-learning courses:**
  - Courses hold ordered lessons whose text can reuse e-library items. A course quiz is a CBT test.
  - A different officer with `elearning.approve` moderates each course. Learners see a course only once it is approved and a teacher of their class has assigned it.
  - Progress resumes at the first unfinished lesson.
  - Assignments allow one submission each, which the teacher marks and gives feedback on. Progress exports to Excel and PDF.

## Phase 11: store and inventory

- **Stores and items:** stores can sit at any unit. The item catalogue at HQ holds consumables and serialised assets, with categories and units of measure from Configuration Centre.
- **Ledger:** every movement is a line in an append-only ledger, written under a store row lock. Overdraws are refused.
- **Movements:** receipts with serial numbers, damage, loss and adjustments with configured reasons, stock counts that post their differences, and two-step transfers between stores.
- **Requisitions:**
  - A unit can requisition only from stores at its own unit or above it.
  - Approval needs a different officer and cannot exceed the requested quantities. Small requisitions can be approved automatically below a scoped quantity threshold.
  - Issues are transactional and record asset serials. A different officer must acknowledge receipt.
- **Alerts and reports:** low-stock alerts go to the inbox. Balance, ledger and requisition reports export to Excel and PDF. There are no prices or procurement features.

## Phase 12: inspection and supervision

- **Checklists:** versioned checklists hold scored, yes-or-no and text items grouped by section. The default template covers infrastructure, attendance, teaching, lesson notes, coverage, materials, safety and records.
- **Scheduling:** scheduling checks that the inspector has rights over the school.
- **Recording:** only the assigned inspector records an inspection. At the start of the visit the system takes a snapshot of the school's attendance, lesson note, diary and open-finding indicators. Evidence files are private.
- **Findings:** each finding has a severity, recommendation, responsible officer and deadline. The default deadline is a policy.
- **Submission and review:** submission requires every scored and yes-or-no item. Review is by a different officer.
- **Follow-up:** the responsible officer updates findings, and someone else verifies them. The update history is retained.
- **Reports:** activity, average score and overdue reports export to Excel and PDF. Nothing is published outside the portal.

## Phase 13: educational intelligence

- **Indicators:** 17 indicators, each shown with its numerator and denominator:
  - schools, enrolment by gender, staff by group, qualified staff and the learner-teacher ratio
  - learner and staff attendance, and missing learner registers
  - performance and pass rate from released results, and results not yet released
  - curriculum coverage and lesson notes awaiting review
  - inspection activity and open actions
  - materials distributed, e-library use and e-learning participation
- **Filters:** unit scope, date, period, term and school classification.
- **Breakdown:** by child unit, with the number of rows set by a policy. Excel uses the wide format and PDF the long format.
- **Configurable layout:** the title, which indicators appear, their order, the display style and the default period are configurable per unit. Units below inherit the layout, which is stored in `registry_views` with kind `intelligence`.

## Phase 14: integration and readiness work done

- The Operations hub and navigation link were added. Learners reach their card, results, tests, courses and the e-library from the hub.
- `tools/operations-due.php` sends overdue-action and low-stock notices to the inbox. It is meant to run daily, and was run once locally with 0 events.
- A test guard now fails any request that returns a server error.
- All 34 new views were compiled and syntax-checked.
- Before each migration a verified backup was taken: 49, 53, 58, 66, 72, 80 and 87 matching table checksums.
- The deployment and pilot plan is in 34. Deferred enhancements are in 35.

## Known limits

- Browser and device acceptance has not been done. The earlier browser sandbox failure is recorded in 29. All views were exercised through Laravel HTTP tests only.
- QR codes have not been scanned with a phone camera.
- Some intelligence and attendance aggregates run one query per school. Register completeness is limited to 200 schools per view. Performance uses up to 300 released sheets per view. Statewide load testing has not been done.
- Media upload size depends on the PHP upload limit, so large videos need a separate hosting decision.
- Guardian access, SMS, email and offline mobile apps are excluded, as recorded in 08.
