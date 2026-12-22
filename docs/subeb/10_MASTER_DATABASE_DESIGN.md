> **Phase 4 hybrid update**  Phase 4 installed web_entries, web_revisions, web_media and web_links. The entry holds the publication pointer and optimistic lock version. WebRevision::published filters the live revision and publication date. See 16.

# Master database design

The active Laravel application is portal/. One transactional MySQL-compatible database, utf8mb4, InnoDB. Separate public editorial and protected portal boundaries in phase 4. Controller validation, domain services and scope-filtered queries remain inside Laravel. Use private files and queued jobs only where required. Preserve the existing PHP dependency family. No connection to the inherited tree.

## Installed tables

- migrations tracks two forward migrations in portal/database/migrations. No rollback or reset required to initialise.
- lgas, classifications, employment_categories, roles and permissions use unique codes and editable names. Resolve codes at runtime. Approved list changes require controlled maintenance. Do not infer authority from an LGA.
- units has unique code, kind, active flag, parent FK, optional geographical and classification FKs and parent/kind/active index. School creation requires an authority parent plus classification and geography. HQ owns departments, units and authorities. Nested administrative units are allowed. Create-only hierarchy avoids reparenting cycles. Add effective membership history before permitting reorganisations.
- users has unique email, hashed password, remember token and active flag. password_reset_tokens stores time-limited hashed challenges by email. Development delivery goes to private local storage.
- permission_role uses a composite primary key. assignments binds user, role and unit with unique tuple, revocation and timestamps. Audit events retain changes. Recursive SQL starts from active nonrevoked grants for the requested right and traverses active descendants. Visibility is the union of explicit scopes. Global access administration requires the HQ scope. Platform baseline is protected. An employee title never grants access.
- audit_events retains action, actor where known, JSON identifiers and indexed creation time. private_images links opaque UUID to unit and uploader, with original bytes discarded after re-encoding. No generic public file link. Enforce immutable log retention and separate privileges before deployment.

## Planned relational additions

Phase | New entities and constraints
---|---
4 | pages, revisions, media, publications, topics, navigation. Unique slug and locale, approved revision and publication interval. Public queries see only published sanitised records.
5 | people, staff, learners, guardians, relationships, qualifications, appointments, postings, evidence, unit_memberships, calendar_years, terms, classes, subjects, offerings, teaching_assignments, enrolments, transitions and import_batches/rows. Unique issuer and permanent identifier. No destructive cascades. Lock person before interval changes and reject unauthorised overlaps. Status history and exclusive end dates survive transfers.
6 | card_issues and verification_events. Random token hash unique per issue, expiry, replacement link, revocation, person FK. Reissue transaction locks person and retires old credential.
7 | calendar_days, closures, absence_types, leave_periods, attendance_statuses, attendance_submissions, daily_attendance and revisions. Unique person, placement and date with one eligible record per day. Index unit/date/status. Track missing, eligible and reported days independently.
8 | assessment_versions, components, grade_bands, scores, behaviour_scores, attempts, question_versions, answers, report_revisions, approvals, releases. Unique enrolment/subject/component/attempt, fixed decimals and explicit missing state. Snapshot policy, calculation inputs and released output. Revisions supersede prior records.
9 | scheme_versions, scheme_weeks, note_versions, diary_entries, coverage, reviews. Link actual period to assignment, week and approved note. Preserve original scheme revision on adaptation.
10 | resources, editions, blobs, licences, audiences, usage_events, courses, topics, lessons, tasks, submissions, progress. Reference private object once by digest, recheck rights on delivery. Unique learner/activity progress.
11 | stores, items, categories, measurement_units, assets, requisitions, transfers, acknowledgements, counts, movements and ledger_lines. Unique idempotency key. Lock affected balances in stable order, reject overdraft, use paired debit/credit via transit, reconcile receipts and reverse with compensating entries. Unique asset tag.
12 | inspection_templates, versions, criteria, schedules, inspectors, visits, responses, evidence, findings, actions, reviews, followups. Freeze template per visit, index assigned inspector/date and owner/due/status. Restrict evidence by assignment.
13 | reporting_periods, submissions, metric_definitions, snapshot_versions and metric_facts. Key by scope, period, revision and dimensions. Retain numerator, denominator, completeness and institution membership as of snapshot.
14 | Restore manifests, job failures and operational retention controls as required by pilot evidence.

For all scoped records verify the parent belongs to the authorised organisation, backstop with composite keys where necessary, record actor and timestamps, and index frequent jurisdiction/period filters. Validate writes under concurrency. Apply privacy review and retention before any real data. No payroll, KEMIS balances or marketer tables.


## Phase 5 local addendum

See 19_PHASE_5_REGISTRY_ARCHITECTURE.md and 20_STAFF_AND_LEARNER_DATA_DICTIONARY.md for the active relational extension. The education and controls migrations follow website. No KEMIS data migration. Use historical event foreign keys for later attendance and results.

## Phase 5B
Four migrations dated 2026_12_19 add org_edges, scope_rules, definition_versions, print_versions, issued_forms, inbox, muted_events and report_presets. They extend units, unit_history, catalog, import_batches and registry_views. See 26 for control ownership and 27 for atomicity.

## Phase 5C additions
2026_12_20_000001_registry_closure adds planned_moves and school_changes, print_versions.layout and people.directory_order. Pending nullable uniqueness is per unit. Completion or cancellation clears the pending marker. School changes retain the prior classification and operational reference before each profile change. The scoped policy engine continues to use scope_rules. No external identity or account dependency was added. Fresh installation and backup restore verified 49 portal tables locally.

## Phases 6 to 14 tables
Migrations `2026_12_21_000001` to `000007`. All foreign keys are enforced. Uniqueness protects against concurrent duplicates.
- Foundation: definitions (versioned designs, schemes and checklists) and workflow_steps (append-only history).
- Cards: id_cards (one current card per person, hashed and encrypted handle) and card_checks.
- Attendance: attendance_registers (unique by kind, unit, class key and day), attendance_marks, attendance_corrections (one pending per person and register), staff_leave and calendar_closures.
- Results: result_sheets (unique by class and term, frozen scheme), scores (unique by sheet, person, subject and component; one decimal), behaviour_ratings, result_comments, result_revisions, questions, cbt_tests (frozen question copies) and cbt_attempts.
- Curriculum: schemes, scheme_weeks, lesson_notes, lesson_versions, lesson_files and diary_entries (unique by class, subject, day and period).
- Learning: library_items, library_access, courses, course_lessons, course_classes, course_assignments, submissions (unique by assignment and person) and lesson_progress.
- Store: stores, inventory_items, assets (unique by item and serial), requisitions, requisition_lines, stock_transfers and stock_moves (append-only ledger; balance is the sum).
- Inspection: inspections (frozen checklist and indicator snapshot), inspection_responses, inspection_evidence, findings and finding_updates.
- Intelligence: no new table. Layouts are stored in registry_views with kind intelligence.
