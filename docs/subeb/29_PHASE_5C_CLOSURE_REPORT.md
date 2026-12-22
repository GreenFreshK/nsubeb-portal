# Phase 5C closure review

**Recommendation: withhold functional sign-off.** The automated suite passed. Browser acceptance is pending and the historical coverage limits below matter for statewide use. Production commissioning is a separate decision. No Phase 6 work, real institutional data, public rollout or external notification delivery.

## Verified locally

- Dedicated MariaDB 10.4.32 at 127.0.0.1 port 3387, nsubebdev, runtime registry_app. Only portal storage/phase5-db was started when found offline on resumption. Console startup logged InnoDB recovery and the server became ready. Cause of the earlier stop was not established. The original storage/dev-db and shared services were left alone. Existing host-specific grant warnings under skip-name-resolve did not prevent the loopback account connecting.
- Migration 2026_12_20_000001_registry_closure created school_changes and planned_moves, extended print_versions and indexed people. Fresh schema nsubebcheck83bff4b0 passed migration and repeat seed. The last logical restore restore5b6dc5e8e03c matched 49 table checksums. Laravel read 32 synthetic staff. See storage/c-install.txt and storage/c-resume-backup.txt. This verifies the local restore path only.
- Full suite with PHASE5_TEST=1 and php vendor/bin/phpunit passed 46 tests and 1241 assertions in 175.178 seconds with 86 MB reported memory. See storage/c-end.txt. Includes FoundationTest, DesignPreviewTest, WebsiteTest, RegistryTest, PhaseBTest and PhaseCTest. No known regression in this run.
- Two four-process registration waves generated eight different staff and eight different learner IDs. Each wave allowed one competing transfer request per target and rejected the other three. A separate scheduled move race produced one application and three skips. See storage/c-race-* and storage/c-due-*. Synthetic race data remains in the development database.
- New appointment and organisational-unit summaries bring report selections to 21. The tests opened current and dated XLSX files and extracted PDF text. Dated checks compare dates and counts plus specific unit totals and register and appointment identifiers. Additional tests cover before/after enrolment, posting, classification and jurisdiction changes. No claim that every rendered cell or layout was inspected.
- Controlled dashboard populations covered a new group, category and subcategory, primary and secondary postings, expiry, distinct qualification holders, withdrawn learners, class and level distributions, transfer counts and a ratio of four active learners per eligible active teacher. See [31](31_DASHBOARD_AND_HISTORICAL_RECONCILIATION.md) for population rules and scope.

## Dynamic Configuration Compliance

[Configuration register](CONFIGURATION_REGISTER.md) details storage, UI, scope, permissions, inheritance, tests and fixed safeguards. All UI changes below await browser verification.

- Policy and hierarchy supports allowed import families, selected optional and required columns, contact-update restrictions, manager capability checks, cancellation, repeated-key checks and first-error handling. Owner-scope settings govern the workbook envelope. Per-target rules run again in preview and execution. Duplicate database inserts always remain prohibited. The manager setting restricts the confirming officer. It does not implement independent two-person batch approval.
- Scheduled hierarchy changes require different HQ officers. Scheduling, approval and execution check permissions and relationships. Existing parent drift or invalid changes lead to conflict. Run php tools/structure-due.php every minute. Actual execution time controls historical effect, including when workers are late. No system scheduler or service was installed.
- Templates and notices supports dynamic categories, plain text headings, ordered sections and typed fields, inline or stacked labels, duplication, immutable issued versions, recipient roles, event delay and muting. Tests exercised new template groups and categories, issuance, required input, replacement, duplication and notification isolation. In-app delivery only. Full event and preference combinations remain open.

## Performance

See [30](30_REGISTRY_PERFORMANCE_OPTIMISATION.md) for all four workload sizes, query counts and memory. The 10000-row rollback benchmark moved from 36.212 to 22.353 seconds preview and 44.157 to 33.552 seconds execution, with 161341 versus 82469 statements. This was a CLI experiment with no durable outer commit. One overlapping trial failed. Separate reruns completed. Learner listing at 116138 records moved from 1781.96 to 15.67 ms for 20 rows. A later run at 116146 measured 22.79 ms. This excludes full page rendering and dashboard calculation.

## Blocked and partial requirements

Chrome's isolated sandboxed DOM attempt produced zero bytes. storage/c-browser.log records GPU process termination and encryption errors. Earlier browser logs also showed startup failures. There is no evidence establishing a single cause for all renderer failures. No normal profile or global security setting was changed. Zero of the 26 browser workflows passed in this exercise. No new screenshots. Use [32](32_MANUAL_BROWSER_ACCEPTANCE_GUIDE.md) including local synthetic account rotation and both workbooks. The helper was syntax checked, not used to reset existing passwords automatically.

The [functional register](08_REQUIREMENTS_AND_ACCEPTANCE_MATRIX.md) remains open for manual review, all-scope reconciliation, archived and missing historical records, changing academic parents and mixed workload reliability. Initial workbook parsing remains synchronous. Long optional policy keys are bounded by storage. Independent import approval, if required, needs a stakeholder decision. Review all remaining combinations before certifying unrestricted historical reports. A future acceptance update must record actual reviewer results and screenshots.

The [production register](PRODUCTION_READINESS_REGISTER.md) separately requires MFA, HTTPS, supported infrastructure and dependencies, malware scanning, recovery rehearsals, monitoring, password recovery, privacy assessment, independent review and load testing. No legal compliance or production readiness determination is made.
