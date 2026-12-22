# Phase 5 implementation report

16 December 2026. Local synthetic development. Acceptance remains open. No Phase 6 functionality was started.

## Working application

Open the authenticated organisation directory and follow School directory, Staff directory, Learner directory or Configuration Centre. Manage access administers roles and permission assignments. Website CMS retains the hybrid design and adds versioned publication settings.

- A. Published navigation and service ordering, branding and logo, colour stylesheet, global contact summary, footer copy and rearrangeable homepage blocks. Existing chairman, public statistics, private previews and editorial separation retained. Branding defaults when no revision is published.
- B. Directory-based creation and scoped school profiles with multiple education levels, address and contact fields, private images, operational status, reference classifications, organisation subtypes and audited changes of reporting line.
- C. Sessions with current selection, term and week dates, education levels, classes, subject offerings, subject and class teacher assignments, optional typed progression rules and historical placements.
- D. Permanent staff namespace, optional official number, dated appointments, category ancestry, duration limits, status flags, expiration counts, single primary posting, additional dated assignments, qualification verification, external education references and private supporting images linked to awards, appointments or transfers.
- E. Permanent learner namespace, school-specific admissions, multiple linked guardians with primary designation, placement and enrolment history, status changes, archive and restoration. Staff and learner records can exist without accounts. Controlled suspended account creation, activation with private setup and suspension are separate from permissions.
- F. Transfer requests, optional review, approval, date correction, rejection and receiving acknowledgement, optional stage roles and advisory target dates. Closing the previous assignment, recording the new one and removing direct old-unit account grants run in one transaction.
- G. Five create/link workbook types, three restricted contact update templates, validation preview, error workbook, recent batches, confirmation, duplicate and stale update checks. Nineteen supported Excel/PDF report selections include filtered registers, qualifications, posting and transfer history, class lists, employment, gender, status, education, LGEA and ratio summaries.
- H. Scoped directory dashboard cards and distribution drill-down links, selected-unit presentation overrides, titles, activity periods, column selection, ordering, visibility and list/bar displays. Ratios use eligible active staff with unexpired appointments and eligible learners at schools in the common authorised scope. Zero teaching staff yields unavailable.
- I. [Test evidence and limitations](23_PHASE_5_TEST_AND_ACCEPTANCE_REPORT.md) includes the full regression run, browser checks, measurements and screenshots. Fresh migrations and repeat seed passed. The final automated run passed 32 tests and 491 assertions. Later changes to role lifecycle, evidence links and class filtering were not browser-tested. One-time concurrency smoke test encountered and then resolved a deadlock in the tested workload.

## Dynamic Configuration Compliance

See the [configuration register](CONFIGURATION_REGISTER.md) for each control, interface, authority, examples, persistence and exclusions. Seed names do not drive appointment or eligibility decisions at runtime. The automated workbook test created External specialists and Visiting specialist and exercised template codes, registration, filters, dashboard and exported cells. Browser QA created a separate Fellowship and Field tutor, registered staff, filtered, requested reports, archived and checked the historical label. The CMS logo and process persistence checks were separate. The synthetic command-line process check did not restart MariaDB.

## Schema and reuse

New tables are catalog, school_profiles, school_levels, class_groups, class_subjects, people, appointments, postings, secondary_postings, enrolments, placements, teaching, qualifications, guardians, guardian_links, movements, registry_files, import_batches, registry_views, registry_changes, external_references and unit_history. Existing roles, units and classifications were extended. [Architecture](19_PHASE_5_REGISTRY_ARCHITECTURE.md), [data dictionary](20_STAFF_AND_LEARNER_DATA_DICTIONARY.md), [KEMIS register](21_KEMIS_CODE_REUSE_REGISTER.md) and [workbook guide](22_BULK_IMPORT_AND_EXPORT_GUIDE.md) cover keys, code adaptation and operations.

## Files

New portal files include AGENTS.md, config/education.php, app/Education.php, RegistryView.php, RegistryReports.php, Http/EducationAdmin.php, Http/OrganisationChange.php, Http/Sheets.php, Models/Person.php, Appointment.php, Posting.php, Enrolment.php, Placement.php and Guardian.php, database/factories/PersonFactory.php, database/seeders/EducationSeeder.php, six 2026_12_18 migrations, resources/views/education, public/registry.js, tests/RegistryTest.php, tools/registry-* and tools/phase5-database.ps1. Documentation and three PNGs are under docs/subeb.

Existing files changed include app/Registry.php, Publishing.php, Http/Directory.php, Website.php, WebsiteAdmin.php, config/website.php, routes/web.php, routes/website.php, database/seeders/DatabaseSeeder.php, public/portal.css, Blade dashboard, unit, access, CMS form and show, site home, services and layout, tests/FoundationTest.php, tests/WebsiteTest.php and tools/verify-install.php. Existing strategy documents 06, 08, 10 and 13 were copied into the active portal and extended. No edits to legacy source.

## Open acceptance items

- Original local database availability remains blocked by Aria checksum damage. The alternate synthetic instance is separate. No original website records or passwords were copied. Preserve the original data directory and backups until a qualified recovery review. Check installation scripts and database server lifecycle before changing instances.
- Browser verification used direct form submissions from Chrome and a local sandbox fallback. Additional final-build manual and accessibility testing is needed, particularly custom forms, account setup, calendar edits and corrections. No independent sixth unauthorised identity was tested.
- Current role defaults are development examples. Obtain signed permission and approval matrices. Configurable administrative subtypes extend a protected five-kind tree. Fully configurable base edges and jurisdiction as-of reports remain open. Only explicit unit report layouts have local override support.
- Appointment and enrolment reason mapping, staff reassignment exceptions, re-admission number changes and cross-school verified guardian reconciliation need further work. Re-entry currently has status history within the admission. Guardian login is disabled. Appointment changes are permission-gated directly. Only transfers use staged approval. No automatic escalation or future-date worker.
- Photo evidence supports validated JPEG/PNG only. Checklist rules do not block initial bulk creation. No malware scanner, approved retention schedule or orphan-file maintenance. School requirements are advisory. No production recovery channel. Avoid any real or sensitive records.
- Report layouts cover selected columns for register exports. Additional report shapes have fixed safe columns. Transfers are scoped to both endpoints and the current person selection. Historical placement text and some report labels resolve current references. Area summaries cover direct LGEA children. Some non-school postings have no LGEA. No general as-of analytics, arbitrary formula engine, template library, notification rules or multi-level policy inheritance.
- Batches are bounded synchronous uploads with in-memory parsing. No background worker, interrupted-commit fault injection, statewide sustained-load certification or complete spreadsheet threat assessment. Performance numbers are engineering measurements only.
- See the stakeholder register for pending decisions and the test report for the security gates. Production readiness and compliance with the Nigeria Data Protection Act have not been established.

Remain in Phase 5 until open items are reviewed and verified. Digital identity cards and QR verification require separate authorisation.
## 5B superseding findings
See 25 through 28 and the 08 matrix for current database, configuration, recovery, regression and acceptance results. Closure remains open.

## 5C supplement
See reports 29 through 32 and the separate functional register in 08. The administrative foundation is still limited to the approved registry scope.
