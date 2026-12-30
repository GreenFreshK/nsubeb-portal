# Dynamic Configuration Compliance

These are portal controls. The underlying protected behaviours are listed separately. Database-only capabilities do not count as delivered controls.

| Settings and examples | Officer interface and permissions | Storage and scope | History and acceptance |
|---|---|---|---|
| Website title, subtitle, uploaded logo, primary and accent colours, footer, homepage order and visibility | Website CMS, Branding, cms.settings plus edit and editorial rights | web_entries and web_revisions, statewide | Immutable revisions and separate publisher. WebsiteTest, cache clear and process check |
| Main menu, contact summary, service destination or unavailable state, statistics, chairman | CMS Navigation, Contact, Digital service, Public statistic, Executive Chairman. cms.navigation, cms.settings, cms.statistics or editorial rights | Published revisions only, statewide | Order, visibility and public rendering tested. First published custom menu or service list supersedes the fallback |
| Roles, role grants, permission mapping and user assignments | Manage access, access-manage at HQ | roles, permissions, permission_role, assignments | New roles start empty. Rename, ordering and archival are supported. Archival checks active assignments and workflow references. Revocation and audit. Protected platform role and access capability |
| Units, parent links and geographic classification | Organisation directory and unit details, structure-manage. Configuration Centre, org and classification, references.manage | units, unit_history, classifications, catalog. Existing scope for creation, HQ for parent changes | Tested new subtype, cycle rejection and history. Structural types retain protected meanings |
| Employment groups, categories, subcategories, statuses, work classifications, designations, appointment and posting types, qualification types | Configuration Centre, references.manage at HQ | catalog. Permanent and temporary are starter groups. Eligibility and maximum days are fields | Stable codes, archival, snapshot on appointment, audited changes and non-overwriting seeder tests. New group exercised in import, dashboard and export |
| Levels, calendar, terms, weeks, class levels, subject groups, subjects and progression rules | Configuration Centre with references.manage. School profile and staff assignment forms with academic.manage | catalog, class_groups, class_subjects, teaching, placements | Session switch and progression tests. Same-level transitions permit repetition. Current session preselects forms |
| Ownership, operation, ward, community, education, reasons, relationship, external issuer, gender and enrolment status | Configuration Centre, references.manage | catalog, statewide | New choices resolve by active code, inactive rows retained. Not all families individually tested |
| Additional fields and documents | Configuration Centre, forms.manage at HQ. Text, date, number, visibility, order, mandatory flag. Document checklist per register and appointment or category | catalog, extras, registry_files. Global fields, scoped records | Custom field, protected file and missing staff evidence checks. Required evidence gates transfer requests. School evidence is a checklist only |
| Transfer procedure | Configuration Centre, workflow.manage. Codes staff-transfer and learner-transfer. Extra review, review/approval/receipt roles and target days | catalog and frozen movements.policy per request | Preserved across workflow change. Required approval and acknowledgement cannot be removed. Deadlines are advisory |
| Report title, columns, widget order, visibility, list or bar display and reporting days | Directory, Configure dashboard and exports, reports.manage | registry_views. Explicit selected unit overrides HQ. Without an explicit selection the statewide layout is used | Audit old/new. Local change and cross-unit denial tested. Columns apply to register exports |

## Boundaries and gaps

Protected in code are route capabilities, scope checks, five base jurisdiction kinds, field types, reference families, ULID namespaces, approved workflow actions, built-in aggregates, date and uniqueness rules, protected identity fields, safe output escaping and file limits. Approval and receipt cannot be configured away. Stable codes never grant login rights. No executable settings.

Remaining operational constants include fallback website labels, fixed site page definitions, some footer links, protected government labels, base organisational paths, default report shapes, import caps, role bootstrap, default reporting period, session policies and contact update allowlists. These protect compatibility or constrain local testing. More operational controls are required for full compliance. There is no general policy/template editor, inherited multi-tier override engine, notification editor, arbitrary chart builder or API. The pre-existing employment_categories table is retained for baseline compatibility and is not used by Phase 5 forms. No registry cache is maintained. Changes resolve on the next request.

## Phase 5B additions
[Configuration controls, scope, permissions and acceptance](26_PHASE_5_DYNAMIC_CONFIGURATION_ACCEPTANCE.md) is part of this register. New parent types and groups must remain manageable. Every future phase must document its UI, authority, inheritance, preservation and verification here before acceptance.

## Phase 5C dynamic configuration compliance

Read with 26 for inherited controls. All new browser checks are pending under 32. Application routes were exercised through Laravel tests, independently from visual interaction.

| Configurable control | Interface and storage | Scope, authority, inheritance | History and automated evidence |
|---|---|---|---|
| Group, category and subcategory, classifications, session and term definitions | /registry/configuration, catalog, classifications | Statewide references.manage, configured parent choices | Stable codes, eligibility attributes, before-values from education.config audit and snapshots. PhaseCTest school_versions, independent_school_population, RegistryTest |
| Hierarchy and schedules | /scope, catalog, org_edges, planned_moves, units, unit_history | HQ structure-manage, two distinct active officers, recheck both, no grant by classification | Scheduled parent, previous parent, reason, state and application timestamp. test_scheduling and four concurrent processes |
| Import types, optional fields, custom columns, contact changes and controls | /scope and workbook centre, scope_rules, catalog | reports.manage plus registry.import for import-specific policies. HQ lock, closest unlocked effective override. Workbook owner scope for envelope and cancellation. Target unit for applicable columns, manager restriction and types | Versions, reset and audit. test_import_controls and PhaseBTest recovery. Column modes exclude, optional or required. Duplicate rejection remains mandatory. Repeated-key option also flags later matching rows after invalid rows |
| Form categories, layouts, sections and fields | /registry/configuration and /library, catalog, print_versions.layout, issued_forms | references.manage for categories, HQ forms.manage for authors and issued forms. Closest published code on unit path | Saved draft, copy, publish, supersession, archival. Issued body and version. test_library and test_definitions |
| Notices and recipients | /library, notice_group and notice_category catalog entries, print_versions, inbox, muted_events | Published scoped templates, active recipient role on authorised path, per-user mute. In-app only | Unique version and event keys. test_library verifies recipient, denial and mute. Full scheduler event matrix pending |
| Reports, periods and charts | Directory filters and Configure dashboard and exports, registry_views, report_presets, scope_rules | reports.manage, ancestor fallback, report locks. registry.report, registry.export and current module view for output | Query families in RegistryReports. 31 documents comparisons and legacy limits. Historical charts cannot reproduce every past layout |

Supported engines in code include hierarchy boundary kinds, two-officer authorisation, calendar validation, non-executable text tokens, three printable field types, 30-field layout limit, event producers, immutable identity and duplicate constraints, 100-row commits, 10000-row workbook maximum, 500 PDF and 5000 Excel row ceilings. These bound code behaviour, privacy, transactional risk and local memory. Import-specific optional keys exceeding the 60-character policy column are not individually configurable. Mandatory or conditional integrity requirements still apply. There is no arbitrary SQL, formula editor or script execution.

## Phases 6 to 13 dynamic configuration compliance

Every control below has a capability-checked portal interface and was exercised through its HTTP route in the named test. Browser verification is pending, as for Phase 5C.

| Configurable control | Interface and storage | Scope, authority, inheritance | History and automated evidence |
|---|---|---|---|
| Module rights and role grants for cards, attendance, results, CBT, curriculum, library, e-learning, store, inspection and intelligence | Manage access. Permissions are seeded once by OperationsSeeder from `Ops::RIGHTS` | HQ access-manage. Reseeding never overwrites later grants | Existing audit of grants. Every module test checks role denial |
| Module limits and options: card batch size, public initials, working weekdays, edit window, CBT attempts, lesson review days, library upload size, low-stock alerts, approval threshold, follow-up days and intelligence rows | /operations/settings, stored in scope_rules | Module manage right at the unit. Effective-dated, inherited down the hierarchy, HQ can lock. Ranges are fixed ceilings in `Ops::POLICIES` | Version rows and policy.version audit. CardsTest, AttendanceTest and StoreTest |
| Card designs | /cards/designs, stored in definitions (card_design) | cards.manage at any unit. The closest published version on the path applies | Draft, publish, superseded and archived states. Cards keep the design version. CardsTest |
| Assessment schemes | /results/schemes, stored in definitions (assessment_scheme) | results.manage. The closest published scheme applies, optionally restricted by education level | Each sheet freezes its scheme id. ResultsTest |
| Inspection checklists | /inspections/checklists, stored in definitions (inspection_checklist) | inspection.manage | Each inspection freezes its checklist id. InspectionTest |
| Reference values: card revocation reasons, attendance statuses with the counts-as-attended flag, leave types, behaviour domains and behaviours, delivery statuses with the counts-as-covered flag, library categories with subcategories, inventory categories with subcategories, units of measure, stock reasons, inspection types, finding severities and lesson-note custom fields | Configuration Centre, stored in catalog. Starter values are in config/operations.php | references.manage, or forms.manage for lesson_field. Statewide | Stable codes, archival and definition_versions. AttendanceTest creates a new status. CurriculumTest creates a mandatory lesson field |
| Workflow roles for lesson-note, diary-entry, result-sheet, course, requisition and inspection | Configuration Centre type workflow | workflow.manage at HQ. An approval_role, when set, is required on the unit path | The separate-officer rule is in code and cannot be configured away |
| Calendar closures and holidays | /attendance, stored in calendar_closures | attendance.manage at the unit. Applies to every unit below | Withdrawal keeps the row. AttendanceTest |
| Schemes of work and local adaptations | /curriculum, stored in schemes and scheme_weeks | scheme.manage centrally, scheme.adapt at the school. The school's own published adaptation applies first | States and superseding, with adaptation parents kept. CurriculumTest |
| Notice templates for the new events | /library (templates and notices) | forms.manage. In-app only | Existing versioning |
| Intelligence title, indicators, order, display and default period | /intelligence, stored in registry_views (kind intelligence) | intelligence.manage. Inherited from the closest configured ancestor | Audit of before and after. IntelligenceTest |

### Fixed logic and justification

- **Calculations stay in code.** The one-decimal integer calculator, competition ranking, rounding half up, the treatment of zeros, ABS and missing scores, scaled CBT posting and the intelligence numerators and denominators are protected. Making them configurable would let a setting change historical results.
- **Approval rules stay in code.** Separation of submitter and approver, the release requirement and revision reasons are protected integrity rules.
- **Resource ceilings stay in code.** Card prints are capped at 500, templates at 500 learners, PDF reports at 2000 rows, checklists at 120 items, scheme weeks at 20, CBT tests at 100 questions and attachments at five per note. These limit memory use and abuse.
- **File types are allowlisted.** E-library accepts PDF, MP3, OGG, M4A, MP4 and WEBM. Notes and evidence accept PDF, JPG, PNG and, for notes, DOCX. Content is sniffed. Allowing arbitrary types would be a security risk.
- **Card fields are allowlisted.** Birth dates, contacts and confidential fields can never be printed.
- **Public verification output is fixed.** It shows only the status, number, holder type, validity and optional initials.
- **Workflow states are fixed.** The states and their transitions are code, so configuration cannot skip approval.
- **No executable configuration.** All definitions are validated plain-text lines. There is no SQL, formula or markup.

## Phase 2 additions (17 December 2026)

| Control | Interface and storage | Scope and authority | History and evidence |
|---|---|---|---|
| Permissions `impersonate.view` (read-only) and `impersonate.act` | Manage access, listed under the "Impersonation" permission group. Seeded once by OperationsSeeder | Default grants: platform administrator, HQ administrator (subeb-administrator) and LGEA administrator. Editable afterwards. Scope comes from the unit tree through Registry::units | Assignment audit. ImpersonationTest revokes the grant and shows eligibility disappear |
| Policy `impersonation_minutes`, default 60 and range 5 to 480 | /operations/settings, stored in scope_rules | access-manage. Effective-dated, inherited down the hierarchy, HQ can lock it | ImpersonationTest sets 15 and checks the session expiry |
| Policy `signed_in_days`, default 7 and range 0 to 30 (0 = until the browser is closed) | /operations/settings, stored in scope_rules | access-manage. Read at headquarters level when a person signs in. A new password or a closed account still ends every remembered sign-in (owner request, 29 December 2026) | Checked in the browser: sign-in leaves a remember cookie that lasts 7 days |
| Setting `DEMO_SITE` (config/demo.php), default false | .env of the demonstration server only (name in .env.example) | Server administrator. Lets the sample-data commands demo-fill --real, demo-usage and demo-results run on that server; no screen changes it, by design, because it must never be on for real use | Used on nsubeb.org, 30 December 2026 |
| Videos kept in Cloudinary (video_id "cld:..."), App\Bunny::direct | learning_items.video_id | Temporary exception to "videos only from Bunny" for the online demonstration (owner decision, 30 December 2026); to be removed when the Bunny library is reconnected | Checked on nsubeb.org, 30 December 2026 |
| Roles `emis-officer`, `lgea-monitoring-officer`, `ict-staff`, `examination-officer` | Rows in roles and permission_role, created as data by `nsubeb:demo-seed` through Registry::access. Editable in Manage access | Granted only to demo accounts by the seed | Role audit. DemoStateTest checks the resulting scopes |
| Designations `designation-ict-staff`, `designation-examination-officer` | Configuration Centre catalog, created through Education::configure by the seed | references.manage | definition_versions |

Fixed in code, with justification:
- **Eligibility rules for impersonation.** These are security semantics. Permission scope and the unit tree remain the configurable inputs.
- **The list of actions blocked while impersonating** (the guard call sites). This protects separation of duties.
- **View mode refusing every non-GET request.** Read-only must mean read-only.
- **The protected platform role and access-manage holders can never be targets.** This prevents takeover of the access control itself.

## Phase 3A additions (17 December 2026)
| Control | Interface and storage | Scope and authority | History and evidence |
|---|---|---|---|
| Portal branding: state name, board name, short name, logo, favicon, primary and accent colours, report header lines, report footer, default signatory | /configuration/branding (linked from Configuration Centre), stored in definitions family `branding`, code `portal`. Images are re-encoded to PNG in private storage and served by /brand/asset/{id} only while a published branding references them | New permission `branding.manage`, at an HQ unit. The closest published version on the user's dashboard unit path applies; guests see the most recently published HQ branding | Draft, publish and archive with every version kept. Contrast is checked on save. ShellTest::test_branding_change_appears_in_layout_login_and_css |
| Menu item visibility | config/menu.php defines sections, items, icons, URLs and order. Visibility comes from permission codes granted in Manage access | Item shown when the user holds its permission (root items: at an HQ unit). Section audience comes from assignment unit kinds, a permission or a linked learner, never role names | ShellTest revokes cbt.manage from the teacher role and the item disappears |
| Theme (light, dark, system), sidebar rail and dashboard unit | Top bar controls, stored in users.preferences. While impersonating they are kept in the session only | Per user. The dashboard unit must be one of the user's own assignment units | ShellTest theme and unit-switcher tests |

Fixed in code, with justification:
- **Menu structure in a file.** Each item maps to a route that exists in code. Who sees it is data.
- **Design tokens and contrast targets.** These are the accessibility baseline. Brand colours feed the tokens and are validated.
- **Upload types and sizes for branding images:** PNG, JPEG or WebP, 512 KB for the logo and 64 KB for the favicon. SVG is refused to avoid script in images.
- **Public website branding stays in the website CMS** (Phase 4 design) and is separate from the portal branding.

## Phase 3B additions (18 December 2026)
| Control | Interface and storage | Scope and authority | History and evidence |
|---|---|---|---|
| Impersonation reasons | Removed (owner, 19 December 2026): HQ and LGEA offices oversee the schools and enter at any time without a reason | None | Who entered, whom, when and what was done stay in the impersonation log. Phase3BTest, ImpersonationTest |
| Default impersonation mode | /operations/settings, policy `impersonation_default_mode` (1 = act, 0 = view), stored in scope_rules | access-manage. Resolved at the actor's widest impersonation unit, can be locked at HQ | Versioned scope_rules rows. Phase3BTest::test_default_mode_follows_the_policy_and_act_mode_still_blocks_protected_actions |
| Report export right | Permission `reports.export`, granted to roles in Manage access. Defaults: subeb-management-officer, lgea-administrator, school-administrator, head-teacher; demo emis-officer | The export is refused unless the right covers every unit in the result | Every export writes `report.export` to the audit with the fingerprint. Phase3BTest::test_exports_match_the_screen_and_need_the_export_permission |
| What counts as active or inactive in the directories | Catalog `eligible` flag on enrolment, employment, operation and work entries (Configuration Centre) | references.manage | Catalog history |
| Menu links to the directories | config/menu.php: /schools, /lgeas, /learners, /staff, each with its registry page as a child | Permission codes as before | ShellTest menu-link test covers every item |

Fixed in code, with justification:
- **Choosing the target by permission breadth.** The eye button enters as the active office user at the unit who holds the most distinct permissions. This is a security selection rule, not an operational value. HQ can still choose another eligible user from a dropdown, and every Phase 2 eligibility rule is checked again on submit.
- **Return-to after Exit.** Only relative paths on the same site are accepted (`Impersonation::safeReturn`), which prevents open redirects.
- **`Reports::MAX_ROWS = 5000` per synchronous result.** This is a resource ceiling until queued exports exist. Above it, the result asks the user to narrow the filters.
- **The fingerprint covers the data, not the time.** It hashes the key, columns, rows, totals and filters, so the same selection gives the same fingerprint on screen and in PDF, Excel and CSV. The time and user are printed beside it.
- **Directory page size of 25 rows.** This is presentation only; exports always contain the whole result.
- **The Poppins font and the design tokens** are the accessibility and visual baseline. Brand colours still come from the branding definition.

## Phase 4A additions (18 December 2026): HQ academic standards
| Control | Interface and storage | Scope and authority | History and evidence |
|---|---|---|---|
| Academic sessions (name only, for example 2026/2027; the stored code 2026-2027 is derived and not shown) and terms (First, Second or Third Term; vacation date, next-term resumption date, times school opened) | /standards/calendar. Catalog types `session` and `term`, columns `status`, `vacation`, `resumption`, `days`. Internal term `starts`/`ends` are derived (`AcademicCalendar::deriveTermDates`): a term ends on its vacation date and starts on the previous term's resumption date; session span from its terms (`spanFromTerms`). They are kept because attendance, enrolment, placement and the calendar guard need to know which term a day is in. The earliest term on record has no previous term; its start is kept as recorded. Times school opened (`catalog.days`) is entered by HQ, otherwise computed (weekdays per `attendance_weekdays` less closures) and cannot exceed the computed figure. Terms must follow calendar order. Columns `midterm_starts`, `midterm_ends`, `midterm_report` are no longer used (owner decision, 18 December 2026); dropping them needs a migration | calendar.manage at HQ. Closed periods cannot be edited | Audit `calendar.session.saved`, `calendar.term.saved`. Phase4ATest::test_sessions_are_names_only_and_terms_carry_the_dates |
| Lifecycle planned → open → closed, current session and term | /standards/calendar (Make current, Open, Close, Reopen). `catalog.status`, `catalog.eligible` | Close: calendar.manage plus a reason (5+ characters) and the checklist confirmation. Reopen: calendar.reopen plus a reason. Both refused while impersonating | Audit `calendar.closed`, `calendar.reopened`, `calendar.current`, `impersonation.blocked`. Phase4ATest::test_session_close_blocks_enrolment_and_placement_and_reopen_rules |
| Deleting a session added by mistake | /standards/calendar, "Delete session" on each session that is not current or closed. `AcademicCalendar::deleteBlockers` and `deleteSession` | calendar.manage at HQ plus a reason (5+ characters). Refused while impersonating. Refused while the session is current or closed, or one of its terms is current, it has classes (so learners placed), or its terms have result sheets, CBT tests, lesson notes or schemes of work, or a curriculum, grading or format standard names it. Terms cannot be deleted on their own (a session has at most three) | Audit `calendar.session.deleted` keeps the deleted session and term rows. Phase4ATest::test_a_session_added_by_mistake_can_be_deleted_only_while_unused |
| Deleting a standards item added by mistake (education level, class level, school type, subject, choice group, behaviour domain, trait, rating) and draft versions (curriculum) | Delete button beside Edit on each standards page. `Standards::usage` checks every foreign key that points at the item (found from information_schema, so new modules are covered), standards and choice groups that name its code, and report-card behaviour ratings | The page's HQ right; refused while impersonating. Refused, with what uses the item, while anything does; set it inactive instead. Only drafts never published can be deleted; published versions are archived | Audit `standards.deleted` and `standards.version.deleted` keep the deleted row. Phase4ATest::test_standards_items_added_by_mistake_can_be_deleted_only_while_unused |
| What a closed session or term blocks | /standards/calendar policy matrix. Definitions family `calendar_policy`, code `matrix`, at HQ (versioned). Defaults in `AcademicCalendar::DEFAULTS` until HQ publishes one | calendar.manage | Definition versions. One guard, `AcademicCalendar::assertWritable` |
| Working days | Computed: weekdays from policy `attendance_weekdays` minus `calendar_closures` | attendance.manage / calendar.manage | Shown on each term card |
| Education levels, class levels, order, progression | /standards/levels. Catalog `education`, `level` (`position`, `short_name`) and `progression` | references.manage at HQ | Audit `standards.education`, `standards.level` |
| School types and the levels they offer. NSUBEB list (owner, 19 December 2026): ECCE (ECCE levels), Primary school without ECCE (Primary), Primary school with ECCE (ECCE + Primary), Junior Secondary School (JSS). Every other type is deleted when unused. A type still used by old records (retired DEMO, DEV and QA schools, school history) is inactive and not listed. Types have no Active switch: a type is listed or deleted | /standards/school-types. `classifications` + new table `classification_levels` | references.manage at HQ | Audit `standards.school-type`. Rule `Standards::classLevels`, enforced on class creation |
| Subjects and choice groups | /standards/subjects. Catalog `subject` (`short_name`, `help`) and `subject_choice` (`choices` JSON: choose, subjects) | subjects.manage at HQ only. Schools get 403 | Audit `standards.subject`, `standards.subject_choice`. Phase4ATest::test_school_and_lgea_users_cannot_manage_standards |
| Class subjects per curriculum version and class level (status, report order, min/max) | /standards/class-subjects. Definitions family `curriculum` (body: session, source, levels) | subjects.manage; every bulk edit saves a new draft version | Definition versions |
| Grading systems, one per education level (marks or comments) | /standards/grading, `App\Grading`. Family `grading_system`; marks to two decimals, no overlaps | grading.manage at HQ. Used as soon as saved | Definition versions with officer; audit `definition.publish`, `standards.grading.deleted` |
| Result formats, one per education level: number of CAs (1 to 16), CA and exam marks, what the report card shows | /standards/formats, `App\ResultFormat`. Family `assessment_scheme`, code `result-format.EDUCATION` | formats.manage at HQ. Used as soon as saved | Definition versions with officer and audit |
| Behaviour traits, rating key, comment bank | /standards/behaviour. Catalog `behaviour` (under `behaviour_domain`), `behaviour_rating` (position = value). Family `comment_bank` | formats.manage | Audit and definition versions |

**Curriculum source (registered).** The seeded subject matrix follows the *Revised Basic Education Curriculum*
(NERDC 2025): the approved subject list signed on 8 September 2025 and published by the Federal Ministry of Education,
effective from session 2025/2026. ECCDE learning areas are marked "Provisional — to be confirmed by NSUBEB".
**Earlier-version override:** if NSUBEB keeps an earlier curriculum for some levels or sessions, HQ publishes another
`curriculum` version (different code or effective session) in /standards/class-subjects; nothing is fixed in code.

Fixed in code, with justification:
- **The activity list** in `AcademicCalendar::DEFAULTS` (enrolment, score entry, CBT transfer, formal CBT, attendance, lesson notes, approval, publication, printing). Each activity is tied to code call sites, so a new activity needs code anyway. Whether each one is blocked is data (the policy matrix).
- **Close cascades from a session to its terms.** This is a consistency rule: an open term inside a closed session would contradict itself.
- **Format totals of 100, 1 to 16 CAs and exactly one exam** (owner, 19 December 2026). Comparable report cards need one total; the exam is constant. A level with comment results has no marks.
- **Grade bands to two decimals, from 0 to 100 with no gap or overlap.** This makes every average map to exactly one band.
- **Report option keys** (`Standards::OPTIONS`). Phase 8 renders each one, so each key needs code. Whether each is on is data, per format version.
- **The second-officer rule** applies to HQ schemes made on /results/schemes (`assessment_scheme` without the `result-format.` code). It can be switched off with the policy.

## Phase 4A: Nasarawa sample data
- LGEAs and school names are real reference data; school codes are provisional (`NS-<LGA>-<nnn>`) and every school is "To be confirmed by NSUBEB" (school_profiles.extra `verification`, `source`). LGEA HQ towns are in `units.responsibility`.
- No official logo is stored; branding uses the text placeholder until NSUBEB supplies one.
- People are synthetic (`people.extra.sample = true`). `nsubeb:sample-purge` retires them.

## Owner follow-up, 18 December 2026: generated codes, subject classifications, class subjects, checklist report
| Item | Where configured | Who | History |
|---|---|---|---|
| Codes, order and short names | Generated by `Standards::autofill` on every standards save: code = prefix + slug of the name (`subject-civic-education`), unique with -2, -3; order = next position; short name (education, level, subject) = initials, or the first three letters of a one-word name, numbers kept, unique per type (`CE`, `CE2`, `JSS4`). Definitions take their code from the title; rating keys use `rating-{value}`. Editing keeps the code | Not typed by staff. Short name and order can be changed in the edit modal | Audit of the save |
| Subject classification (Core, Optional, and any HQ adds) | /standards/subjects, "Subject classifications". Catalog `subject_category`; each subject's `parent_id` | subjects.manage at HQ. Delete refused while subjects use it | Audit `standards.subject_category` |
| Bulk add of subjects | /standards/subjects, "Add many subjects": one per line, `Name` or `Name, Classification`; up to 200; existing names skipped; an unknown classification refuses the whole paste | subjects.manage | Audit `standards.subject.bulk` |
| Subjects assigned to a school's classes, with subject teacher | /class-subjects (school menu "Class subjects"). Table `class_subjects` (class_id, subject, `active`, `assigned_by`, `assigned_at`, migration 2026_12_25_000001); teacher in `teaching` (a change ends the old row and keeps it) | The school: `ClassSubjects::canManage` = academic.manage assigned directly at the school. HQ and LGEA see it read-only (school.view) and assign for a school by impersonating a school user in act mode | Audits `class_subjects.assigned`, `.curriculum`, `.activated`, `.deactivated`, `.deleted`, with on-behalf-of when impersonating |
| Removing a class subject | Deactivate (kept, hidden from results and lesson notes) or Delete (only while no scores, CBT tests, lesson notes or diary entries use it, `ClassSubjects::usage`) | As above | Audit |
| Auto-assign from the curriculum | /standards/class-subjects, "Auto-assign subjects": class levels, optional LGEA, optional subjects on or off; adds the published curriculum's core subjects (and optional if asked) to every matching class in the current session; never re-activates what a school deactivated | subjects.manage at HQ | Audit `class_subjects.auto_assigned` |
| Calendar activity `class_subjects` | `AcademicCalendar::DEFAULTS` (blocked when the session is closed). Every class-subject write calls `assertWritable` | calendar.manage (policy matrix) | calendar_policy versions |
| Pre-close checklist report | /standards/calendar?check={term}. `App\Reports\ChecklistReport` (key `pre-close-checklist`): results not released, registers not submitted, transfers pending, classes without active subjects; PDF, Excel and CSV through the reporting toolkit | calendar.manage; export needs reports.export | Audit `report.export` |
| Toast position | Top right (`.toasts` in public/admin.css, design tokens) | Fixed: one layout for every page | n/a |

Fixed in code, with justification: the code prefixes (`Standards::CODE_PREFIX`) keep codes stable and readable across environments; the four checklist checks match the modules that can block a close, so each check needs code.

The seed now picks the current session and term only on a first run; once HQ has chosen, closed or moved on in the calendar, re-running nsubeb:demo-seed keeps that choice.

## Owner decisions, 18 December 2026 (later): mid-term columns dropped, term comparison
- **Mid-term calendar dates removed.** Migration 2026_12_25_000002 drops `catalog.midterm_starts`, `midterm_ends`, `midterm_report` (6 sample term rows held values; nothing read them). The mid-term report card options went with the former result formats on 19 December 2026.
- **Term and session comparison** at /compare (menu "Compare terms", HQ and LGEA; right intelligence.view; exports need reports.export). `App\Reports\CompareReport` puts 2 to 6 recorded terms or sessions side by side for one area, its total and each child area, with change and trend. Every figure is `Intelligence::measure` for that period, so it equals the Educational intelligence page. Indicators chosen per request (`CompareReport::MEASURES`); the row cap is the existing policy `intelligence_rows`.
- Fixed in code, with justification: which way is "better" for each indicator (`MEASURES`, e.g. fewer learners per teacher is better). This is a definition of the indicator, like the indicator formulas protected in `Intelligence::INDICATORS`. The 6-period limit keeps the PDF readable on A4.
- **Curriculum cards removed from /standards/class-subjects** (owner request, 18 December 2026). The Curriculum versions list, the subject-by-level matrix and the bulk-edit form are no longer shown; the page keeps Auto-assign. The published `curriculum` definition (NERDC 2025, v1) is unchanged and still drives auto-assign and "Fill from curriculum". **Gap:** HQ cannot change or republish the curriculum in the UI until an editor is brought back (the save actions in `Standards::saveCurriculum` remain). Copy of the removed view section: lines 18–50 of the previous resources/views/standards/class-subjects.blade.php.
- **Assign subjects, KEMIS format** (owner request, 18 December 2026). One form at /class-subjects/bulk (green "Assign subjects" button on /class-subjects; "Auto-assign subjects" on /standards/class-subjects opens the same form). Step 1 chooses where, Step 2 has subject rows with a green add button.
  - *HQ and LGEA offices* (academic.manage held at an office unit, `ClassSubjects::officeSchools`): tick class levels, optionally one LGEA or school; subjects only, no teachers. Only missing subjects are added; a school's deactivation is kept. HQ reaches every school, an LGEA its own.
  - *Schools* (academic.manage at the school): tick one or many classes; every row needs a teacher, or "No teacher yet" (the way out; an existing teacher is kept). The teacher is set in each ticked class and can be changed per class on the class page.
  - The curriculum-based auto-assign (`Standards::autoAssign`, audit `class_subjects.auto_assigned`) is removed; audit is now `class_subjects.bulk_assigned`.
- **Optional is the default classification** for Add subject and Add many subjects (owner: core subjects are few). The default is chosen by the stable code `subject-category-optional`; HQ can still pick any classification.
- **Searchable dropdowns** (owner request: "drop2search"). `public/select-search.js`, loaded on every page, replaces the old "Find an option" box (removed from public/registry.js). Every select with 10 or more options, or marked `data-searchable`, becomes a dropdown with a search box inside, optgroup headings and keyboard use; `data-plain` opts out. Our own code (no library, CSP-safe). Fixed in code: the 10-option threshold and the 300-item display limit (type to narrow), both interface constants.
- **/class-subjects redesigned**: header with a searchable school picker that switches on choice, school banner, stats, and class cards grouped by level (subject chips, teachers progress bar, View and Edit).
- **Class subjects are per class, never per session** (owner decision, 18 December 2026). Migration 2026_12_25_000003 creates `level_subjects` (school, class level, subject, active, assigned_by, assigned_at) and drops the per-session `class_subjects` after copying it (backup storage/app/private/restore5ba71ea3eafd.sql, 94 checksums). A class is the HQ class level (Primary 1 …); every arm (Primary 1A, 1B) in every session inherits its subjects (`ClassSubjects::ofClass`), so a school assigns once. Teachers stay per arm and session in `teaching`; a new arm takes over the teachers of the same arm in the previous session if they are still posted (`ClassSubjects::inheritTeachers`, called when a class is created). Results, lesson coverage, the pre-close checklist and the school profile read `level_subjects`. Level writes follow the current session's calendar lock for `class_subjects`; teacher writes follow the arm's session.
- **LGEA → school filter on the assign form**: choosing an LGEA lists only its schools (`data-filter-by` / `data-parent` in public/admin.js); the server also refuses a school outside the chosen LGEA. "All LGEAs" and "All schools" still assign statewide.
- **Deleting a session: records only, no reason** (owner rules, 18 December 2026). `AcademicCalendar::deleteBlockers` no longer refuses a session for being current, closed or holding the current term; only records block it: classes (and placed learners), any table that references the session or its terms (foreign-key scan: results, CBT, lesson notes, schemes, …) and standards that name it. No reason is asked; the audit `calendar.session.deleted` keeps the deleted session and terms. Deleting the current session leaves no current session until HQ makes another current. Arms (class_groups) stay per session by design (owner: a level may have A, B, C one session and A, B the next).
- **Sessions & terms page size of 5 sessions** (`Standards::SESSIONS_PER_PAGE`, 19 December 2026). Presentation only: each session shows its three term cards, so five keeps the page readable. No record is hidden, and the other pages still offer every active session.
- **Grading systems: one per education level, used at once** (owner decision, 19 December 2026). Replaces the Phase 4A rule that a second HQ officer publishes a dated grading version: `App\Grading`, page /standards/grading. A saved change applies immediately; there is no effective date, draft or publish step. `standards_second_officer` no longer covers it. Each save is still a version in `definitions`, with the officer and the audit record.
  - Every grade covers a range of marks, together 0 to 100. Overlaps are refused. With a gap, the change waits and the last complete grades stay in use. Consecutive whole marks (69 then 70) are complete; a mark between them takes the lower grade. Comment results use the same grades (owner: A, B ... F, not words), so there is no separate comment grading.
  - Results not yet approved follow the grading system in use. Approval pins the version (`result_sheets.grading_id`), and returning a sheet releases it.
  - Pass mark: set on each marks system (default 40).
- **Mid-term standing bands removed** (owner, 19 December 2026), with the matching report option.
- **School types** (owner list, 19 December 2026): ECCE, Primary school without ECCE, Primary school with ECCE, Junior Secondary School (`AcademicStandards::TYPES`).
- **Result formats by level** (owner, 19 December 2026). Replaces the Phase 4A formats, their assignments per session, mid-term options and the policy `school_format_choice`. What a report card can show is the fixed list `ResultFormat::SHOW`, because each item is code in the card; HQ ticks among them per level.
  - Marks or comments: HQ chooses for each level. The sample data starts ECCE with comment results; HQ can give it marks like the other levels. `ResultFormat::SHOW_COMMENTS` lists the items that make sense without marks.
  - A format belongs to sessions (owner, 19 December 2026). A session that is closed, or where the level already has results, keeps its format; a change then starts by itself with the next session. Before that it is used at once. Every new session takes the newest format automatically. /standards/formats lists the format of each session as the archive.
  - No later change reaches an old session (owner rule, 19 December 2026). `Results::lockOld` runs when a session closes, when a newer one becomes current and before a grading change. It keeps with each sheet its grades (`grading_id`), the wording of subjects, traits, rating key and board (`result_labels`), and the school's name. Reopening a session does not unlock it. Approval locks a sheet in the current session too.
  - A subject comment has at most 300 characters (fits the report card). A blank comment prints the remark of the chosen grade.
  - The seeded marks (Primary 20+20+60, JSS 10+10+20+60) are starting points from the owner's examples.
- **Behaviour and comments** (owner request, 19 December 2026): `App\Behaviour`, /standards/behaviour. Affective and psychomotor skills, ratings and comments are added one or many at a time and used at once. The comment bank no longer has drafts, effective dates or bands that must cover 0 to 100: a comment is for a range of averages or for any average, and several may share a range. Fixed limits: ratings from 1 to 10 (the score box and the card have room for no more), a comment of 300 characters, 30 rows in one save, 100 comments in the bank. The scale teachers rate on is the highest active value in the key.
- **Bulk learner admission** (owner request, 19 December 2026): `App\BulkAdmission`, /learners/bulk. Configurable: religions (Configuration Centre type `religion`; Islam and Christianity only, owner decision), who admits (rights learner.create and learner.enrol per role), learners per list (`bulk_admission_rows`, default 200, /operations/settings), photos per user per day (`ai_pages_daily`, default 200). The PDF writing sheet takes as many learners as the Excel template, 20 to a page, or fewer when chosen (owner, 19 December 2026).
  - Fixed, with reasons: names, gender and religion only (owner: onboarding must stay simple); Excel and photos only into a class with no learners (owner: no repeated lists); the old learner, learner-update and placement workbooks are closed by default (`Scope::CLOSED_IMPORTS`, HQ can open them at /scope); a required extra learner field does not stop a bulk admission.
  - Learner user IDs are made by the portal (`App\LearnerNumber`): STU/2026/LAF-LEP/00001. Configurable: each school's code (HQ, school profile). Fixed, because the owner set the pattern: STU, the year admitted, the local government letters (first three of its name; KRU for Karu and NEG for Nasarawa Eggon, to tell them apart), and one count for each school that never restarts.
  - Learner passwords (`App\LearnerLogin`). Configurable: who may change them (right `learner.password` at HQ; policy `learner_password_schools` for LGEA offices and schools, at state, LGEA or school level). Fixed: six letters and digits without look-alikes, for young learners; at most 20 wrong tries for a user ID in 15 minutes, because IDs can be guessed.
- **Promotion and enrolment** (owner request, 19 December 2026). Configurable: the next class of each class level (/standards/levels), dropout and repeat reasons (/promotion-reasons, right `references.manage`; types `dropout_reason` and `repeat_reason`), parents' status (type `orphan`), who promotes (right `learner.enrol`), who approves double promotion (right `promotion.approve`, HQ only), who sees enrolment figures (right `reports.export`). Fixed, with reasons: the five outcomes, because the figures depend on them; a dropout always needs a reason, chosen from the list and never typed so that figures can be compared, and nobody is promoted automatically (owner); ages are as at the first day of the session and no age is refused (owner).
- **Certificates** (owner request, 19 December 2026). Configurable at /certificate-design (right `references.manage`, headquarters), for each education level: whether a certificate is given, title, ribbon, wording, title of the head of the school, colours; for the board: name, title and signature picture. Board name and logo come from Branding. Who graduates learners: right `learner.enrol`. Who cancels a certificate: right `promotion.approve`. Fixed, with reasons: the layout and A4 portrait (one look for the whole state; owner's choice), the three colour sets (checked to print well), the check code of 12 characters and its barcode type (certificates already printed must stay readable), the number format (it is on paper already given), at most 50 certificates in one PDF (memory), graduation only from the last class of an education level.
- **Staff onboarding and records** (owner request, 20 December 2026). Configurable: the lists at /staff-lists (right `references.manage`, headquarters; catalog types `staff_qualification`, `higher_degree`, `teaching_qualification`, `specialization`, `staff_rank`, `designation`, `grade_level`, `employer`) with codes and history; subjects at /standards/subjects; what a qualification asks next and whether an employer is paid by government, as marks on the entry; who adds staff and keeps records (right `staff.onboard`); who may change staff passwords (right `staff.password`, policy `staff_password_schools`, 0 at first); approval of transfers (policy `staff_transfer_approval`, 0 at first); youngest age (policy `staff_min_age`, 15); people in one list (policy `bulk_admission_rows`).
  - Fixed, with reasons: the four parts and their questions, because the owner named them; states and local governments (`config/nigeria.php`, 37 and 774, set by the Constitution); the user ID pattern STF/2026/LAF-LEP/00001, the same as for learners, where the year is the year the person was added; passwords of four letters and four digits; Head Teacher cannot be renamed or removed, because certificates print that person's name.
- **Charts, poster and zones** (owner request, 19 December 2026). Since 20 December 2026 the zones are the political wards. Configurable: the wards of each local government and their schools (/wards, right `zones.manage`: LGEA offices and HQ), and the name, colour and logo on the poster (branding). Fixed, with reasons: the paper sizes, because one drawing fits them all; chart colours, because they were checked for colour-blind readers and always mean the same thing; at most 13 areas in a chart, the rest shown together, so names stay readable (the tables show all).
- **Transfers** (owner request, 19 December 2026). Configurable: who sends and takes in (right `learner.enrol`), the reasons (Configuration Centre type `reason`), whether headquarters approves first (policy `transfer_approval`, 0 at first because the owner wants transfers to be easy). Fixed, with reasons: the learner stays in the same class, because a change of class is a promotion decision; only released report cards are open to the new school.
- **Arms of classes** (owner decision, 19 December 2026): `App\ClassArms`, /class-arms. Configurable: each school's arms, and who registers them (right `arms.manage`; defaults school EMIS officer, school administrator and head teacher for their own school, LGEA administrator and HQ for the schools in their area). Fixed, with reasons: letters A to H are offered as shortcuts and any other name can be written; at most 30 arms a class, against mistakes; arms in use cannot be deleted; closed sessions keep their class names.
- **AI service** (owner request, 19 December 2026): `App\Ai`, /configuration/ai, right `ai.manage`, table `ai_providers`. Since 20 December 2026 the KEMIS team lead, not head office, chooses the service and the model, tests it, decides what AI may be used for and switches it on or off (owner decision). Keys are only in .env and never shown or audited. The list of services and their addresses is fixed in config/ai.php so that a key cannot be sent to another address.

## Marks entry and central e-learning (20 December 2026)

**Configurable**

| What | Where | Who |
|---|---|---|
| Columns and maximum of each mark | Result format, /standards/formats | HQ |
| Decimal places in a mark (`marks_decimals`) | /operations/settings | `results.manage` |
| Whether photos of mark sheets may be read by AI (`ai_marks_scan`, off at first); photos a day | /configuration/ai (KEMIS) | `ai.manage` |
| Who enters marks | rights `results.enter`, `classes.all`; teaching assignments | access pages |
| Which option a learner takes in a choice group | learners' subject options page | school |
| Who writes central content, for which subject, class and dates | /content/developers | `content.assign` |
| Who publishes it | right `content.review`, never the writer | access pages |
| Topics by week and day | /content/scheme | `scheme.manage` at HQ, or the assigned developer |
| Column, dates, minutes, attempts, which attempt counts, pass mark, when scores show, mixing | each test | teacher or developer |
| Extra minutes for a learner | results page of the test | teacher |
| What is allowed in a closed term (`cbt_practice`, `formal_cbt`, `cbt_transfer`, `lesson_notes`) | calendar lock matrix | HQ |
| Share of a video that counts as watched (`video_watched`, 80%) | /operations/settings | `content.assign` |
| Video storage | .env (names in .env.example) | server administrator |

**Fixed, with reasons**

- One transfer for each test and class: a second one could change results unseen. Later changes are corrections.
- Scaling is share of the test times the column maximum, rounded to the mark step, halves up. One rule everywhere, so any score can be checked by hand.
- Several correct answers earn all marks or none: simple to explain to a child.
- 10 seconds of grace after the deadline, for slow lines.
- Badges at 3, 7, 14 and 30 days; days follow Africa/Lagos. The same goals for every child.
- At most 100 questions in a test, 150 in an import, 5 options, 5 PDF files in a lesson, 8 MB a file: limits against mistakes.
- Question statistics need 10 learners, and compare the best and weakest 27%, the usual measure.
- Video parts count at no more than twice playing speed, so a page cannot claim a whole video at once.
- The five question types and the workflow steps: each needs its own code.

## Customer service chat (20 December 2026)

**Changed on screen** at /support/settings (right `support.manage`; every save is a new version of the definition `support` / `chat`): chat on or off, guests allowed, title, name of the team, greeting, away answer, working days and hours, longest voice note (15 to 300 seconds), topics, ready answers. Accounts of the team: /support/team. Roles and rights: Manage access.

**Fixed, with reasons**

- Pictures up to 8 MB and voice notes up to 6 MB; 40 messages a minute and 60 files an hour in one chat; 120 new guest chats an hour from one address: limits against misuse. They are wide because a whole school shares one address.
- A guest's chat stays on the device for 7 days, because school computers are shared. The team keeps it.
- "Online" means the desk was open in the last 75 seconds; typing shows for 6 seconds: technical.
- How often the page asks for news (0.5 to 30 seconds): technical, a balance of speed and load.
- The team page can give only the two customer service roles, so a lead can never create a stronger account.
- Text of the notices inside a chat ("is helping you now", "This chat is finished"): kept in code.

**The assistant** (20 December 2026). Changed on screen: its answers (/support/answers, the text before each change stays in the audit history), on or off and its name (/support/settings), and the policies `ai_support_chat` (may it use the AI service) and `ai_support_daily` (questions a day, right `ai.manage`). Fixed, with reasons: an answer is given when at least half of the question is recognised, and offered as a guess from a quarter (measured with trial questions); at most 12 written answers go with one question to the AI service; it gets 20 seconds; two misses or 45 seconds without an answer bring a person; learners' words never go to the AI service, because they are children.

## Public website and management staff (C36, 20 December 2026)

**Changed on screen** at /admin/website: every text, person, department, figure, picture, link, colour and the order of the home page; each change is a new version. The order of people, departments and pictures is changed with arrows and stays in the audit history. Policy `website_two_officers` (0 = an officer who may publish does it alone, 1 = a second officer approves; first value 0, because the owner asked for easy editing by KEMIS or SUBEB). Rights `cms.*`: first given to kemis-support-lead and subeb-administrator, changed in Manage access. Lists at /staff-lists: departments of SUBEB, departments of an LGEA, designations of office staff.

**Fixed, with reasons**

- Parts of the site, places of pictures and the icons to choose from (config/website.php): each needs its own layout.
- Pictures up to 8 MB and 6,500 pixels, kept as WebP in 1,600 and 640 pixels: speed on phones and protection of the server.
- A browser keeps a published picture for ten minutes: speed. A picture taken off the site can stay that long in a browser that has seen it.
- The banner changes every 6.5 seconds, can be stopped, and stands still for visitors who ask for less motion: accessibility.
- The quick links and the list of digital services (until services are published on screen): first version of the layout.

## Shared notes, use without internet and wards (C37 to C39, 20 December 2026)

Configurable as policies, with history: `shared_note_auto`, `shared_note_weight`, `shared_note_ratings`, `shared_note_uses`, `shared_note_lead` (right `content.assign`); `offline_use`, `offline_days` (right `access-manage`). On screen: whether a book may be kept (library officer, for each book), the wards of an LGEA (/wards), the name, colour and logo of the app (branding).

**Fixed, with reasons**

- Three different people for a shared note, one rating for each person, no rating of an own note, and only other schools count: fairness of the vote.
- Stars from 1 to 5: a scale everybody knows.
- Assessed tests and videos need internet: fairness of examinations; the owner's decision for videos.
- Practice is marked by the portal, never on the device: no page holds a correct answer before the test is handed in.
- At most 150 pages and 200 books in one list for a device: room on small phones.
- What a kept page is: the list KEEP in public/sw.js, because each kind of page needs its own check that it can be shown later.
- The first ward names (resources/wards.php): the official list. Offices change them on screen.

## Staff email (C41)
- Configurable at /mail/settings (with history in the audit log): domain of Board addresses (nsubeb.com), sender name and address, reply address, whether the Board mailboxes work, the rights line under every email, and the texts of the automatic emails (welcome, password reset, password changed).
- Fixed: the form of an address (first.surname, then middle.surname when first name and surname are the same, then first.middle.surname, then a number): one rule everybody can guess. A Board address is never given again: mail meant for a person who left must not reach somebody else.
- Fixed: at most 500 people in one call to Brevo (Brevo's own limit per request). The Brevo key lives only in .env.
- Fixed: emails are never sent to .invalid, .test or .example addresses, nor to the Board address of a sample person.

## KEMIS credit (C42)
- Fixed: "Powered by KEMIS" and https://www.kemisng.com (`App\Branding::POWERED`, `POWERED_URL`, `PRINTED`). Owner decision of 21 December 2026: the builder of the system is named on every page and printout; it is not a setting of the Board.

## School register (C50)
- Data, not settings: schools, codes and wards come from NSUBEB's register and are changed at /schools and /wards.
- Fixed: the mapping of the register's ward spellings to the portal wards (resources/school-register-wards.php), a one-time aid for this file.
- Fixed: classes by type on import (PRY: primary with ECCDE, ECCDE only for child care centres, special education for deaf/special; JSS: junior secondary). Each school can be changed afterwards.

## Real schools and wards (C48)
- Data, not settings: the list of schools comes from NSUBEB's file and is changed at /schools like any school; the suggested wards in resources/school-wards.php are a one-time aid from the INEC 2015 polling units and every one can be changed at /wards.
- Fixed: provisional codes NSB-<three letters of the LGA>-<number>, until NSUBEB gives official school codes (they can then be changed at /schools).
- Fixed: the classes of a school by its name on import (ECCDE only for child care and nursery centres, special education for schools for the deaf, primary with ECCDE for the rest); each school can be changed afterwards on its profile.
- Fixed: sample staff never get a Board address, so a made-up person never holds a name a real officer may need.

## Pictures in Cloudinary, videos in Bunny (C53, 22 December 2026)

- Owner decision: every picture is kept in Cloudinary, every lesson video in Bunny Stream. Test accounts first; the Board's own accounts before go-live.
- Settings only in .env (names in .env.example): CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, CLOUDINARY_API_SECRET, CLOUDINARY_FOLDER (nsubeb-test while testing), CLOUDINARY_KEEP_LOCAL (true while the test account is in use). Bunny: BUNNY_STREAM_LIBRARY_ID, _API_KEY, _CDN_HOSTNAME, _TOKEN_KEY, _WEBHOOK_KEY. Fixed values: none in code; the cache time of a fetched picture (one day, App\Images::CACHE_SECONDS) is technical, a changed picture gets a new version.
- App\Images is the only way to keep a picture: passport photos and record pages (registry/), school photos (units/), logo and certificate art (branding/), website pictures (website/), email pictures (mail/) and the pictures among private files (files/: questions, lessons, mark sheets, support). PDFs, sound and other files stay on the server.
- Pictures go up as authenticated assets; the browser never gets a Cloudinary address, each module serves its pictures after its own access check. Without the settings, or when Cloudinary does not answer, a picture stays on the disk (logged) and nsubeb:images-to-cloud sends it later and checks it by fetching it back.
- Table cloud_images (migration 2027_01_14_000001): one row per picture and account, so a change of account is a new run of nsubeb:images-to-cloud.

## Course player (C54, 22 December 2026)

- The Up next wait after a video ends is fixed at 5 seconds in public/lesson.js. Justification: it is a screen behaviour, not an operational rule; the learner can press Play now or Stay here. The share of a video that counts as watched still comes from the policy video_watched.
- Course order comes from the scheme of work (week, day) set by headquarters; nothing is fixed in code.

## Videos without internet and usage reports (C55, 22 December 2026)

- offline_video_days (policy, access-manage): days a downloaded video stays on a device, default 7, at most 7 (owner: up to a week). Bounded also by offline_days.
- offline_video_height (policy, access-manage): largest picture height of a downloaded video, default 360, 240 to 720.
- Fixed: downloaded videos sit in the browser cache ns-videos (sw.js, lesson.js); a technical name, not an operational rule.
- Fixed: Platform use counts the last 7 days for "Used it in the last 7 days". Justification: it is the meaning of the column; the term and the area are chosen on the page.

## Learning centre, offline download, progress by subject (C57)
- offline_days (policy, access-manage): default changed from 14 to 7 days (owner decision, 26 December 2026: the download of everything lasts a week).
- Fixed: a learner reads a PDF only in the portal's reader. Justification: owner decision on copyright, 26 December 2026; not a setting so that no office can open downloads by mistake.
- Fixed: a video starts the next one by itself when it ends, and the next page is fetched when 25 seconds or 15% are left. Justification: behaviour of the player, not an operational rule.
- Fixed: a device fetches a video again only when less than two days of its keep are left. Justification: saves data on re-download; the keep itself is the policy offline_video_days.
- Fixed: heat colours of Learning progress use one hue in six steps (0, under 20, 20 to 39, 40 to 59, 60 to 79, 80 and more). Justification: reading aid; the numbers are always written in the cells.
- Fixed: the planners show Monday to Friday as the days of the scheme (scheme_items.day). Justification: the scheme of work is entered by day; the days come from the scheme, not from code.
- Fixed (C58): a school's practice test draws only on the school's own questions. Justification: owner decision, 26 December 2026; SUBEB's questions already reach learners as SUBEB practice.
- academic.manage (permission, Roles and access): now also held by Head Teacher and EMIS Officer (owner decision, 26 December 2026); changeable on the page Roles and access.
- Fixed (C59): teachers' pages use the current term of the current session (catalog eligible), set by headquarters in Sessions and terms. Justification: owner decision, 26 December 2026; the current period itself is configurable.
