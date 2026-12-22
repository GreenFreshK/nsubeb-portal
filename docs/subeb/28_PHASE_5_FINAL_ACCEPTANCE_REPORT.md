# Phase 5B acceptance decision, 17 December 2026

**Acceptance withheld.** Local synthetic development only. No public deployment, real personnel or learner imports, external messaging or Phase 6 work.

## Database and changes

[Investigation and recovery evidence](25_PHASE_5_DATABASE_STABILISATION_REPORT.md). Original storage/dev-db remains offline with damaged mysql.db and mysql.proxies_priv. Six preserved copies match. Cause undetermined. Shared XAMPP excluded. Active dedicated MariaDB 10.4.32 at 127.0.0.1 port 3387 uses storage/phase5-db and nsubebdev. Runtime registry_app has DML only. SQL shutdown, restart, FK rejection, transaction rollback and authentication exercised. Final private logical restore matched 47 checksums and returned 24 staff through Laravel. Clean nsubebcheck0ce56830 installation ran migrate, seed twice and migrate again. See storage/b-install.txt. Supported-version migration and Oracle MySQL compatibility remain unverified.

Four migrations add org_edges, scope_rules, definition_versions, print_versions, issued_forms, inbox, muted_events and report_presets. Modified units, unit_history, catalog, import_batches and registry_views. Changes include config/database.php, routes, app/Scope, History, Library, ImportQueue, RegistryView, Registry, Education, HTTP organisation, education and spreadsheet handlers, education views, local tools and tests. See PHASE_5B_PROGRESS.md by stage. Reuse register 21 covers the KEMIS patterns retained in portal.

## Dynamic Configuration Compliance

[Configuration register](CONFIGURATION_REGISTER.md) and [5B controls and limitations](26_PHASE_5_DYNAMIC_CONFIGURATION_ACCEPTANCE.md) form the detailed compliance schedule. Officers can configure new organisation types and parent rules, scoped policy values, custom field choices, versioned text and role notices, report preferences and dashboard presentation. Tests exercised inheritance, restrictions, replacement publication, preserved issued text and disallowed template syntax. No executable definitions. Remaining gaps include richer template sections, scheduled organisational changes, independent import controls and full lifecycle tests. Run php tools/expiry-notices.php daily locally for configured expiry events. No scheduler installed.

## Reports and dashboards

As-of staff and learner registers and applicable area, category, group, work, class and gender selections use effective history. Current permission and jurisdiction checks still apply. Archived or reorganised labels depend on available snapshots. Legacy history may be incomplete. School profiles and other unsupported report families cannot be reconstructed as of an arbitrary date. Historical periods, all renamed labels, role combinations and exact figures for every report need independent reconciliation.

Learners per teacher uses eligible current enrolments divided by eligible current teaching appointments on primary postings, excluding expired appointments. A zero teacher denominator is unavailable. Verify active classification semantics and dashboard parity with stakeholders.

## Local evidence

- Full PHPUnit 11.5.50 run with PHASE5_TEST=1, 40 tests, 830 assertions, 17.790 seconds, 84 MB. storage/b-final.txt. The earlier unrestricted learner download exceeded the cap after benchmarks. RegistryTest now checks rejection and narrows that oversized selection.
- PhaseBTest reopened 19 Excel selections and extracted text from their PDF counterparts. Compared title, branding, counts, headings, first values and page labels, checked omission of emergency contact text. Samples include empty results. Recovery fixture produced 101 rows and four pages. See storage/app/private/check-* and multiple.pdf. Text checks cannot assess clipping, fonts or visual quality.
- [Recovery and performance](27_PHASE_5_IMPORT_RECOVERY_AND_PERFORMANCE_REPORT.md) includes 100 to 10000 row timings and concurrency. File validation interruption after ZIP checks left batch count unchanged. Re-upload required. Failure injection is local and controlled. No power-loss claim.
- Security tests included restricted users, content-manager denial, privileged assignment restrictions, scoped access, private images, formula text cells, policy locking, notification template rights and revoked import permissions. Concurrent transfer contention exposed an exception, corrected with a locking read. Independent security review remains required.
- Browser verification blocked. Edge and Chrome with fresh profiles and sandbox enabled reached DevTools but renderer evaluation timed out at login. See storage/secure-check2.txt and storage/secure-chrome.txt. No successful 5B form interaction, browser-submitted workflow or new screenshot for any of the eight roles or 26 scenarios. Existing area-desktop.png, staff-desktop.png and learner-mobile.png predate this run. PHPUnit requests are separate evidence.

## Remaining gates

See [section matrix](08_REQUIREMENTS_AND_ACCEPTANCE_MATRIX.md), [stakeholder decisions](13_STAKEHOLDER_DECISION_REGISTER.md) and [production register](PRODUCTION_READINESS_REGISTER.md). Repeat protected browser workflows and capture mobile and desktop evidence. Resolve the configuration, historical coverage and performance gaps before acceptance. No production readiness or statutory compliance claim.

## Later evidence
Phase 5C local work is documented in 29 to 32. Earlier 5B measurements and browser limitations remain historical observations. The updated acceptance gate is in 08 and 29.
