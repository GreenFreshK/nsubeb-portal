> **Phase 4 hybrid update**  R01 hybrid selected. WEB1b, CMS1 and CMS2 have local evidence in 12. Client content approval and launch gates remain open.

> Phase 1 historical baseline. The approved expanded scope and current local operation supersede this plan. See [requirements](09_UPDATED_FUNCTIONAL_REQUIREMENTS.md), [schema](10_MASTER_DATABASE_DESIGN.md), [roadmap](11_IMPLEMENTATION_PROGRESS.md), [tests](12_TEST_AND_ACCEPTANCE_REGISTER.md) and [current installation](14_PHASE_2_AND_3_IMPLEMENTATION_REPORT.md).

# 08 - Client decisions and proposed acceptance

C = confirmed capability, P = proposed detail or enabling control, O = optional. All acceptance scenarios pending. Evidence baseline in 02 and 03. Use synthetic schools A and B under one authority and C under another, multiple roles and two academic years. Retain test logs, anonymised outputs and reviewer sign-off.

ID | Requirement and baseline | Proposed acceptance evidence | Owner / phase
---|---|---|---
DB C | Fresh database blocked | Two empty installs and repeated reference seeds agree, no inherited data, external calls or fixed IDs, invalid FK rejected | Engineering 3
ACL P | Hierarchy absent | Load all 13 LGAs, change mappings, verify HQ summary, LGEA A+B only, school A only, teacher assigned subset and learner self across URLs, writes, search, export, cache, jobs and private files. Denials return no data or side effects | HQ IT 3
HR C | Staff categories partial | Configure permanent, temporary, PTA, NYSC, contract, volunteer and new category without code. Change category and transfer A to C, retain history, revoke old rights, flag expired service, deny unauthorised document reads | HR 4
REG P | Learner and attendance partial | Admit, promote and transfer without duplicate person, reject overlapping placements, concurrent attendance saves produce one record | Schools 4
RES C | E-results conflicting totals | Signed fixtures cover zeros, absent, fractional, maximums, missing terms, ties, grade boundaries, repeated imports, component 9+, simultaneous edits and corrections. Individual, class, PDF, chart, Excel and sessional figures reconcile. Drafts invisible | Academic lead 5
WEB C | Official site missing CMS | Editor previews all sections in 04, reviewer publishes and retracts, public cannot reach drafts, mobile and keyboard checks pass, no KEMIS links | Communications 6
LIB C | E-library missing | Filter and open authorised text, audio and video. Read-only item has no download grant. Expired, revoked and unlicensed items denied even by old links | Rights owner 7
LMS C | E-learning placeholder | Central lesson available across schools, teacher draft hidden until approved and restricted to assigned class. Learner resumes interrupted work, submits once, receives feedback and sees own progress | Curriculum 7
DIARY C | E-diary undefined | Sign definition first. If planning selected, teacher submits weekly plan and daily coverage, head returns feedback, resubmission retains original and review dates | Heads 8
DATA C | Educational data partial | Invalid workbook yields actionable row errors, repeat upload does not duplicate, period snapshot reconciles enrolment, gender, qualification, staffing, ratios, attendance and performance at each level. Restricted PDF and Excel match | Planning 9
INF O | Infrastructure unconfirmed | Only after approval, validate facility counts by school and census date | Planning 9
OPS P | Readiness unproven | Document threat and privacy reviews, test concurrent exam and publication loads, backup recovery and incident response against agreed targets | IT and privacy lead 10

## Decisions to record before dependent work

1. Which schools, levels, identifiers, authority boundaries and exceptional postings apply? Who can view individual records, approve returns and delegate access?
2. Which employment categories overlap, who validates qualifications, and how are transfers, contract expiry, split posts and sensitive records handled?
3. What constitutes a term, assessment scheme, absence, pass, rank, promotion and approved correction? Supply blank sample report formats and synthetic worked examples.
4. Does diary mean lesson planning, daily record, home communication or another process? Who reviews and when?
5. Which curriculum, languages, formats, offline rights, licences, moderation, assignments, CBT and guardian access are required?
6. Who supplies official branding, content, hosting, domain and publishing approvals? Which indicators, census dates, exports and infrastructure fields are mandatory?
7. Confirm numbers of schools, staff and learners, connectivity, peak usage, pilot cohort, data retention, processing authority, processor locations, support and recovery targets.

Payroll, billing, marketer commissions and referrals are outside this plan. AI, SMS, guardian services and infrastructure require separate decisions.



## Phase 4 design review

R01 supersedes the initial website scope. WEB1a passed for three review-only layouts. Full WEB1 is pending. See [concepts](15_PHASE_4_WEBSITE_DESIGN_REVIEW.md) and [verification](18_PHASE_4_IMPLEMENTATION_REPORT.md).


## Phase 5 local addendum

| Requirement | Evidence | Remaining gate |
|---|---|---|
| CMS controls | WebsiteTest global settings | Editorial visual review after tested CLI restart |
| Registry and history | RegistryTest, registry-qa.mjs | Secondary posting reconciliation, re-entry history and sustained concurrency |
| Reference data | RegistryTest dynamic staff | Full hierarchy and local policy tests |
| Bulk operations | RegistryTest workbook, registry-sheet-qa.mjs | Crash recovery and concurrent update review |
| Reporting | Directory aggregates, scoped exports | Full report library and reconciliation |
| Security | Role and scope tests | Production controls and independent review |

## Phase 5 section acceptance review, 17 December 2026

Every row remains open for browser acceptance. None of the 26 Phase 5B browser workflows executed successfully. R denotes tests/RegistryTest.php, B tests/PhaseBTest.php, F tests/FoundationTest.php, W tests/WebsiteTest.php. Evidence is representative and does not imply coverage of every subcase. Verified refers to local technical acceptance only. Source names are relative to app, app/Http or tools.

| Original section and requirement | Status | Source and interface | Automated or other evidence | Limit on acceptance |
|---|---|---|---|---|
1 CMS controls | Implemented but not fully verified | Website CMS and branding | W | No new browser restart scenario
2 Legacy reuse | Implemented and verified | Education, Sheets, registry | 21 source review, R | Pattern reuse only
3 Identity and hierarchy | Partially implemented | Scope, OrganisationChange, directory | B inheritance_and_tree, R scoped_organisation_and_versions | Scheduled restructuring absent
4 Schools | Implemented but not fully verified | EducationAdmin, school directory | R school_guardian_placement_and_updates | Full profile field audit outstanding
5 References | Partially implemented | Scope, Education, Configuration Centre | B dashboard_and_fields | See 26 for local override coverage
6 Staff | Implemented but not fully verified | Education, staff registration | R dynamic_staff_and_privacy | Field-by-field checks outstanding
7 Groups and duration | Implemented but not fully verified | Education, employment settings | R dynamic_staff_and_privacy | Nested changes across all reports unverified
8 Appointment and posting | Partially implemented | EducationAdmin, history | R secondary_posting_evidence_and_reseeding, race | All change reasons and approval paths unverified
9 Qualifications and documents | Implemented but not fully verified | EducationAdmin, staff profile | R dynamic_staff_and_privacy, F private_image_gate | Malware scanning open
10 Learners | Implemented but not fully verified | Education, learner directory | R enrolment_and_movement | Full field review open
11 Guardians | Implemented but not fully verified | EducationAdmin, guardian section | R school_guardian_placement_and_updates | Portal intentionally disabled
12 Academics | Partially implemented | EducationAdmin, classes and configuration | R session_transition_and_progression | Calendar and promotion variants unverified
13 Progression and movement | Implemented but not fully verified | EducationAdmin, transfers | R enrolment_and_movement, B history | Deadline and correction combinations open
14 Identifiers | Implemented and verified | Education, registration | R registry, concurrent scripts | Local concurrency only
15 Workbooks | Partially implemented | Sheets, ImportQueue, import progress | R workbook, B recovery | File parsing synchronous, see 27
16 Search | Implemented but not fully verified | EducationAdmin, directory filters | registry-benchmark, R | Learner latency and filter combinations
17 Interfaces | Blocked | resources/views/education | B HTTP rendering | Browser layout and usability open
18 Account activation and suspension | Implemented but not fully verified | Access administration and profile | R accounts, F disabled_and_unassigned_accounts | Production recovery pending
19 Dashboard | Partially implemented | RegistryView, directory summaries | B dashboard_and_fields | All denominator, widget and role combinations open
20 Reports | Partially implemented | Sheets, History, RegistryReports, exports | B report_contents and history | Dated families limited, see 28
21 Permissions | Implemented but not fully verified | Registry, access management | F cannot_elevate_privileged_access, B content_only_and_formula | Independent review pending
22 Protection | Partially implemented | Registry, private file routes | F private_image_gate, R | Production register open
23 Scale | Partially implemented | registry-benchmark, worker | 27 measured runs | No production load test
24 Schema | Implemented but not fully verified | database/migrations and seeders, CLI | 25 restore and checksums | Fresh migration and double seed passed nsubebcheck0ce56830. Oracle MySQL unverified
25 Automated tests | Partially implemented | tests, CLI | 28 regression run | Remaining scenarios in 26 and 27
26 Browser | Blocked | secure-browser.ps1, secure-chrome.ps1 | Login timeout | All roles and captures pending
27 Documentation | Implemented but not fully verified | docs/subeb | File review | Stakeholder review pending
28 Stage sequence | Partially implemented | PHASE_5B_PROGRESS.md | Stage records | H incomplete
29 Final acceptance | Blocked | 28 report | Evidence review | No sign-off

## Phase 5B mapping

Sections 1, 3 to 8 and 12 to 13 are partially implemented per 26 and rows 3, 5, 17, 19 and 20. Section 2 is locally verified on the existing dedicated binary per 25, with supported-version qualification open. Sections 9, 10 and 17 are partially implemented per 27. Sections 11 and 14 are partial per row 20 and this matrix. Section 15 remains partial per PRODUCTION_READINESS_REGISTER.md. Section 16 is blocked. Sections 18 and 19 have reports and checkpoints but acceptance remains blocked per 28.

## Phase 5C functional acceptance register
This supplements the 29-section matrix. The production gates have their own register. Manual statuses refer to guide 32. Every browser step is pending.

| Functional area | Local status and evidence | Outstanding acceptance |
|---|---|---|
|Database reliability|Implemented and verified on dedicated MariaDB. 49 restored checksums and Laravel read, fresh migrate and seed twice|Local lifecycle depends on keeping the process running|
|Identity, registration, accounts, guardians, progression, transfers|Implemented but awaiting manual verification. RegistryTest, FoundationTest, two four-process race waves|Guide C, D and H|
|Organisational rules and scheduling|Implemented but awaiting manual verification. PlannedMove and Scope, test_scheduling and four-worker single application|Guide B including cancellation, missed run review and real clock|
|Configuration inheritance|Implemented but awaiting manual verification. Scope, RegistryView, PhaseBTest and test_import_controls|Guide A and B|
|Historical integrity|Partially implemented. History, Sheets, RegistryReports, test_counts_and_dates, test_school_versions and test_history|Legacy snapshots, archived scope, reconstructed academic parent changes, guide G|
|Dashboard accuracy|Implemented and verified for controlled cases in 31, wider reconciliation partial|All scoped chart and drill-down combinations, independent authority configuration, guide H|
|Workbook controls and recovery|Implemented but awaiting manual verification. Sheets, ImportQueue, PhaseBTest, PhaseCTest|Guide F. Initial parsing remains synchronous. Repeat overlapping stress independently|
|Reporting|Implemented and verified for tested selections. Historical content coverage partial|Compare remaining labels, large layouts and period boundaries in G|
|Template and notification controls|Implemented but awaiting manual verification. Library, test_library and test_definitions|Guide E. External channels intentionally disabled|
|Permissions and security|Implemented and verified for automated cases only. FoundationTest, RegistryTest, PhaseBTest, PhaseCTest|Guide H. Full manual abuse review pending|
|Browser|Blocked in automation, zero workflows executed|All workflows in guide 32 including mobile evidence|
|Closure|Withheld|See 29 before any sign-off|

## Phases 6 to 14 functional acceptance register, 17 December 2026

Statuses refer to local technical evidence only. Every row still needs browser and stakeholder acceptance under 34. Details are in 33.

| Requirement | Status | Evidence | Outstanding acceptance |
|---|---|---|---|
| R09, R10 identity cards and QR verification | Implemented, automated tests pass | CardsTest: 3 tests | Phone QR scan, print quality, approved branding and validity periods |
| R14, R15 attendance | Implemented, automated tests pass | AttendanceTest: 2 tests | Browser workflow, real calendar, period attendance decision |
| R04 results, question bank and CBT | Implemented, automated tests pass | ResultsTest: 3 tests | Signed fixtures from the academic lead (08 RES row), approved report card format, CBT load test |
| R13, R12, R07 schemes, lesson notes and diary | Implemented, automated tests pass | CurriculumTest | Diary definition sign-off (decision 4 in 08), curriculum content supply |
| R06, R08 e-library and e-learning | Implemented, automated tests pass | LearningTest: 3 tests. Pages redone and looked at on 20 December 2026 (C32) | Licensed content, media hosting, low-bandwidth device test |
| Marks entry and central e-learning (20 December 2026) | Implemented, automated tests pass (MarksTest, ELearningTest, LearningSeedTest) | docs/PHASE_MARKS_ELEARNING_REPORT.md | Owner browser review, a real AI service reading a real mark sheet, a real Bunny Stream account, CBT load test, review of sample content by subject specialists |
| R05 store and inventory | Implemented, automated tests pass | StoreTest: 2 tests | Store structure and item catalogue from the client |
| R11 inspection and supervision | Implemented, automated tests pass | InspectionTest | Official checklists, mobile field test |
| R16 statewide intelligence | Implemented, automated tests pass for a controlled population | IntelligenceTest | Indicator definitions sign-off and statewide load test |
| OPS integration, pilot and deployment | Prepared | Full suite, docs 33 to 35 | Pilot run, production gates and restore rehearsal |
| Brief Step 3 admin look (Phase 3B) | Implemented: KEMIS-like look recreated in our own CSS, Poppins, light and dark | ShellTest, /ui-kit | Owner visual sign-off in the browser |
| Brief Step 3 directories and dashboards (Phase 3B) | Implemented: /schools, /lgeas, /learners, /staff; school hero dashboard; schools by LGEA | Phase3BTest counts match docs/SAMPLE_DATA_EXPECTED.md | Owner browser walk-through |
| Brief section 44 one-click impersonation (Phase 3B) | Implemented on top of the Phase 2 rules | Phase3BTest: eye flow, scope, policy default, blocked actions | Owner browser walk-through |
| Brief Step 3 reporting toolkit core (Phase 3B) | Implemented: ReportResult with PDF, Excel and CSV exports, fingerprint and audit | Phase3BTest: Excel cells and PDF/CSV fingerprints equal the screen; refused without reports.export | Charts, presets and queued exports in later phases; official report formats from the client |
| Brief Step 4A academic calendar control (Phase 4A) | Implemented: sessions are names only (2026/2027), terms record only vacation date, resumption date and times school opened (entered or computed), with term start and end derived; an unused session or standards item added by mistake can be deleted (never current, closed or in use); sessions and terms planned/open/closed, one current each, close and reopen with reason and audit, one guard `AcademicCalendar::assertWritable` on 25 write paths, versioned lock matrix | Phase4ATest: term close blocks scores, CBT transfer, attendance and lesson notes while release still works; session close blocks enrolment and placement; reopen rules; impersonation blocked; session names and term dates (test_sessions_are_names_only_and_terms_carry_the_dates) | Owner browser check of a term close |
| Brief Step 4A levels, school types and subjects (Phase 4A) | Implemented: ECCDE, Primary and JSS levels, 11 class levels with progression, 5 mapped school types, HQ-only subjects and choice groups, NERDC 2025 class-subject matrix | Phase4ATest: school-type rule, 403 for school and LGEA users, matrix counts | NSUBEB confirmation of ECCDE learning areas |
| Brief Step 4A grading and result formats (Phase 4A) | Grading and formats replaced on 19 December 2026 by the owner requests below. Originally implemented: versioned grading systems and standing bands, four result formats, assignments, report options, behaviour traits, rating key and comment bank; second-officer publishing; used formats frozen | Phase4ATest: gap and overlap refused, total not 100 refused, used format not editable, second officer required | Phase 8 PDF renderer |
| Brief section 45 Nasarawa sample data (Phase 4A) | Implemented: 13 LGEAs, 13 real school names (to be confirmed), synthetic sample people, SAMPLE DATA badge and notice, nsubeb:sample-purge; DEMO-* and DEV-* retired | Phase4ATest and DemoStateTest: counts equal docs/SAMPLE_DATA_EXPECTED.md, idempotent, retired units hidden, purge touches only sample people | NSUBEB confirmation of school names, codes and types |
| Owner follow-up 18 Dec 2026: generated codes, subject classification, bulk subjects | Implemented: no standards form asks for a code; Core and Optional classifications; up to 200 subjects pasted at once | ClassSubjectsTest::test_codes_short_names_and_order_are_generated, test_subjects_are_classified_and_added_in_bulk | Owner browser check |
| Owner follow-up 18 Dec 2026: class subjects assigned by schools | Implemented: /class-subjects with assign rows (subject and teacher), fill from curriculum, activate, deactivate, delete refused when used; HQ and LGEA read-only, act-mode impersonation to assign; HQ auto-assign | ClassSubjectsTest::test_school_assigns_…, test_hq_can_assign_…_impersonating…, test_hq_auto_assigns_… | Owner browser check |
| Owner follow-up 18 Dec 2026: pre-close checklist PDF and Excel; toasts top right | Implemented with the reporting toolkit | ClassSubjectsTest::test_pre_close_checklist_…, test_toasts_sit_top_right | Owner visual sign-off |
| Owner request 18 Dec 2026: compare data across terms and sessions | Implemented: /compare, 2 to 6 terms or sessions, 15 indicators from Educational intelligence, change and trend, by area, PDF/Excel/CSV | CompareTest (4 tests) | Owner browser check |
| Owner request 18 Dec 2026: assign subjects to many classes at once | Implemented: /class-subjects/bulk; HQ and LGEA set no teachers, schools choose a teacher or "No teacher yet"; choosing an LGEA lists only its schools | ClassSubjectsTest | Owner browser check |
| Owner decision 18 Dec 2026: class subjects belong to the class level, never to a session | Implemented: level_subjects; arms inherit; arms and their teachers stay per session | ClassSubjectsTest | Owner browser check |
| Owner request 18 Dec 2026: searchable dropdowns, Optional as the default classification | Implemented: public/select-search.js, subject forms | ClassSubjectsTest | Owner browser check |
| Owner request 18 Dec 2026: delete any session without records, no reason asked | Implemented: AcademicCalendar::deleteBlockers and deleteSession | Phase4ATest | Owner browser check |
| Owner request 19 Dec 2026: pagination on Sessions & terms | Implemented: 5 sessions a page, newest first | Phase4ATest::test_sessions_are_paged_newest_first_and_saving_stays_on_the_page | Owner browser check |
| Owner request 19 Dec 2026: KEMIS-style grading, one system per education level, no effective date, no standing bands | Implemented: /standards/grading; add one or many grades, search, edit, delete one or selected; comment grading for ECCE through result entry and report card | GradingTest (4 tests) | Owner browser check; NSUBEB to confirm the ECCE grades |
| Owner request 19 Dec 2026: school type "Primary school without ECCE" | Implemented | Phase4ATest::test_seeded_standards_match_the_brief | Owner browser check |
| Owner request 19 Dec 2026: result format is the number of CAs (1 to 16) and marks per level, with tick boxes for what results show | Implemented: /standards/formats, preview with made-up learners, report card follows the ticks on screen and in PDF | ResultFormatTest (3 tests) | Owner browser check |
| Owner requests 19 Dec 2026: comment results as an option for ECCE (comment and grade A to F for each subject), moderation, affective and psychomotor skills, old sessions keep their format, edit and preview in modals | Implemented: /standards/formats, /results, report card on screen and in PDF | ResultFormatTest, GradingTest | Owner browser check |
| Owner rule 19 Dec 2026: each session keeps its own result format, and no later change affects old sessions | Implemented: archive table on /standards/formats, `Results::lockOld` | ResultFormatTest (session, closed session and old session tests) | Owner browser check |
| Owner request 19 Dec 2026: add affective skills, psychomotor skills, ratings and bank comments one or many at a time, with a better page and modals | Implemented: /standards/behaviour; ready comments on /results | BehaviourTest | Owner browser check |
| Owner request 19 Dec 2026: bulk learner admission in the KEMIS layout for HQ, LGEA offices, school EMIS and school heads, not teachers; Excel template without updates and only into an empty class | Implemented: /learners/bulk | BulkAdmissionTest | Owner browser check |
| Owner request 19 Dec 2026: AI reads a photographed paper list; HQ can switch AI service and model | Implemented: PDF writing sheet, scan on /learners/bulk, /configuration/ai | BulkAdmissionTest with a made-up AI service | Needs a key from the owner and a trial with real handwriting |
| Owner request 19 Dec 2026: the school's EMIS officer, overseen by the head, registers arms; admission shows arms only for a class that has them; HQ and LGEA offices may do it too | Implemented: /class-arms, /learners/bulk | ClassArmsTest, BulkAdmissionTest | Owner browser check |
| Owner request 19 Dec 2026: learner IDs made automatically, STU/2026/LAF-LEP/00001, each school with its own code and its own count | Implemented: single and bulk admission, school profile | LearnerNumberTest, BulkAdmissionTest | Owner browser check |
| Owner request 19 Dec 2026: learners sign in with a lasting user ID and a password made on registration; HQ keeps or shares password changes; admission number separate and optional | Implemented: /learners/logins, login cards, /login, learner profile | LearnerLoginTest; real sign-in on dev | Owner browser check |
| Owner request 19 Dec 2026: promotion by the school with repeaters and dropouts (with reason), serial classes, double promotion approved by HQ | Implemented: /promotions | PromotionTest | Owner browser check |
| Owner request 19 Dec 2026: enrolment figures by class, gender, age, orphans, repeaters and dropouts, for schools, LGEA offices and HQ, with PDF, Excel and CSV | Implemented: /enrolment, /enrolment/details | PromotionTest | Owner browser check |
| Owner request 19 Dec 2026: enrolment charts on the web and a poster PDF in large sizes; local governments compared for the state, zones (political wards since 20 December) for a local government | Implemented: /enrolment/charts, /enrolment/poster, /wards | EnrolmentChartsTest | Owner browser check and a print |
| Owner request 19 Dec 2026: easy learner transfers with records intact; earlier report cards open to the learner and the new school | Implemented: /transfers, /learners/{id}/record, /my-record | TransferTest | Owner browser check |
| Owner request 19 Dec 2026: enrolment compared between sessions: the last one, 5, 10 and all | Implemented: /enrolment/trends and its poster | EnrolmentChartsTest | Owner browser check |
| Owner request 19 Dec 2026: statistics comparing staff and learners | Implemented: /enrolment/staffing and its poster | EnrolmentChartsTest | Owner browser check |
| Owner request 19 Dec 2026: learners can be promoted into a session that was just added, while the last one is still current | Implemented: /promotions, /enrolment | PromotionTest | Owner is testing it |
| Owner request 19 Dec 2026: dropout and repeat reasons are chosen for each learner from a searchable list, never typed; SUBEB keeps the lists | Implemented: /promotions, /promotion-reasons | PromotionTest | Owner browser check |
| Owner request 19 Dec 2026: Primary 6 and JSS 3 learners are marked as graduated, Primary 6 can go on to JSS 1, and each graduate gets an A4 portrait certificate with a barcode that the public can check | Implemented: /promotions, /graduates, /certificate-design, /verify | CertificateTest, PromotionTest | Owner browser check; scan and print on paper |
| Owner request 20 Dec 2026: staff are added in bulk with basic details, get user IDs and passwords, complete their own record (passport, qualifications, employment, subjects), and can be transferred; SUBEB keeps the lists of qualifications, specializations, ranks, designations | Implemented: /staff/bulk, /staff/logins, /my-profile, /staff/{id}, /staff/transfers, /staff-lists | StaffOnboardingTest | Owner browser check; AI photo with a real service |
| Owner request 20 Dec 2026: customer service chat like WhatsApp (text, pictures, voice notes, at once) for guests and signed-in visitors, answered by KEMIS with their own login | Implemented: chat button, /chat, /kemis, /support, /support/team, /support/settings, /support/report | SupportTest | Owner browser check; a real phone |
| Owner request 20 Dec 2026: AI answers customer service questions first, then a person when more help is needed | Implemented: /chat, /support/answers; AI service optional and off until headquarters approves it | SupportBotTest | NSUBEB reads the first answers; a real AI key |
| Owner request 20 Dec 2026: sign out asks for confirmation | Implemented in the portal layout | SupportBotTest | Owner browser check |
| Owner decision 20 Dec 2026: KEMIS, not head office, decides the AI service, model and use; keys only in .env | Implemented: /configuration/ai | SupportBotTest, BulkAdmissionTest | Owner browser check |
| Owner request 20 Dec 2026: management staff of SUBEB and of each LGEA, by department, with the same bio data as teachers | Implemented: /office-staff, /office-staff/bulk, /office-staff/departments | OfficeStaffTest | NSUBEB confirms the LGEA departments; owner browser check |
| Owner request 20 Dec 2026: standard public website with the Board, directors, welcome message, changeable pictures and a full text for each department, edited by KEMIS or SUBEB | Implemented: /, /chairman, /leadership, /departments, /read/{page}, /admin/website | WebsiteTest | Directors read their texts; names confirmed; real school pictures |
| Owner request 20 Dec 2026: teachers share lesson notes with the state; the note with the best ratings and use becomes the official one | Implemented: /shared-notes | SharedNotesTest | Owner browser check; NSUBEB agrees to the points and limits |
| Owner request 20 Dec 2026: progressive web app; practice, library books, marks entry and most functions without internet; videos only online | Implemented: /offline, /app.webmanifest, public/sw.js | OfflineTest, ELearningTest, MarksTest | A secure address (https); real phones, also iPhone |
| Owner request 20 Dec 2026: political wards of each LGEA instead of zones | Implemented: /wards, resources/wards.php | EnrolmentChartsTest, DemoFillTest | LGEAs check the names and place their schools |
| Owner request 20 Dec 2026: text instead of figures under the website banner; Install app button; no permission questions on opening | Implemented: /, /admin/website | WebsiteTest | Owner browser check; installing on a real phone |
| Owner request 20 Dec 2026: a Board email for every member of staff (first.surname@nsubeb.com, never twice); typed messages with the logo in Summernote with pictures, to all staff, a group or chosen people, through Brevo; recovery through the Board or own email; logins for the Executive Chairman and the Acting Director PRS; sample headquarters staff removed | Implemented: /mail, /mail/settings, /messages, /forgot, /staff/logins | StaffMailTest | Brevo key, domain and mailboxes at InterServer; owner browser review |
| Owner request 21 Dec 2026: bell for notifications; Powered by KEMIS linking to www.kemisng.com on the website, portal, PDFs, workbooks, charts and emails; no demonstration notes on the website; photos of the two officers; staff add their service history; no browser windows | Implemented: layout, /my-profile#service, /staff-service, public/ask.js | StaffOnboardingTest, WebsiteTest | Owner browser review |
| Owner request 21 Dec 2026: Excel and every other file asked first, like PDFs | Implemented: public/ask.js | Headless Edge: Excel, PDF and template ask, Cancel downloads nothing | Owner browser check |
| Owner request 21 Dec 2026: the real list of public primary schools, no demo schools, sample learners in the real schools, wards from online sources, LGEA puts ticked schools in a ward | Implemented: nsubeb:school-list, resources/school-wards.php, /wards, nsubeb:demo-fill --real | SchoolListTest, EnrolmentChartsTest | LGEAs check the 500 suggested wards and place the other 877 schools |
| Owner request 21 Dec 2026: the NSUBEB school register (data(8).xlsx) with official codes and wards replaces every other school, including unknown wards; little or no demo data | Implemented: nsubeb:school-register, resources/school-register-wards.php | SchoolRegisterTest; dev load 1,808 schools | Owner check at /schools and /wards |
| Owner request 22 Dec 2026: all pictures in Cloudinary, videos in Bunny, settings in .env (test accounts now, Board accounts later) | Implemented: App\Images, nsubeb:images-to-cloud, cloud_images; Bunny already in App\Bunny | CloudImagesTest (6 tests, Cloudinary simulated) | Owner: fill .env with the test accounts, run nsubeb:images-to-cloud, try an upload |
| C54 | Learner course player: subject and term courses, week-by-week videos and lessons, teacher lesson plans, practice per week, auto-continue to the next item | Built | ELearningTest::test_a_lesson_is_written_cleaned_published_and_finished, test_a_teacher_adds_teaches_and_keeps_evidence_without_changing_the_lesson; browser check as Zainab Ogah on 22 Dec 2026 |
| C55 | Videos downloaded for use without internet (at most 7 days); platform use and lessons opened or ignored, state to learner | Built | ELearningTest::test_a_learner_downloads_a_video_for_a_week_and_it_is_not_counted_as_watching, test_usage_and_lessons_reports_show_what_learners_open_and_ignore; browser check as Zainab Ogah on 22 Dec 2026 |
| C57 | My subjects; course player with Videos, Reading, My teacher and Practice; next video starts by itself; PDFs only in the in-app reader; one download of everything for 7 days; learning progress by subject at every level | Built | ELearningTest::test_progress_by_subject_and_each_learner_and_pdfs_stay_in_the_portal, test_a_teacher_adds_teaches_and_keeps_evidence_without_changing_the_lesson; OfflineTest; browser checks 26 December |
| C58 | Teachers write practice and assessed questions inside the test; SUBEB questions only for assessed tests; no school or class choice for a teacher; head teachers and EMIS officers assign subject teachers | Built | ELearningTest::test_a_teacher_writes_practice_questions_inside_the_test_and_may_add_subeb_ones_only_to_assessed; ClassSubjectsTest |
| C59 | Teacher scheme of work with weeks ticked as completed; teachers only in the current term and session | Built | ELearningTest::test_a_teacher_sees_the_scheme_of_the_current_term_and_ticks_the_weeks_completed |
| C61 | Use without internet checked with the network blocked: practice runs and is handed in without internet and is marked when connected; scripts stay kept after an update; next video and video progress without internet; stay signed in for signed_in_days (7) | Implemented and checked in Chrome with the network blocked (practice, pages, courses, notes). Video playback without internet still to be checked on nsubeb.org |
