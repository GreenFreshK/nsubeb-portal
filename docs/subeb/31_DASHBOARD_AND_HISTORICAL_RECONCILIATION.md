# Dashboard and historical reconciliation

## Independent expectations
tests/PhaseCTest.php test_independent_school_population creates a synthetic school in DEV-A inside a rollback transaction. The fixture supplies the expectations directly. No dashboard query generates its expected data. Before registration staff total is zero and the ratio is unavailable. The same unit filter is applied as platform, SUBEB HQ, LGEA and a newly assigned school administrator. The authority role tested is LGEA administrator. A second generic authority role has no independent acceptance evidence.

| Metric | Expected after registration | Definition |
|---|---:|---|
|School total / operational / missing status|1 / 1 / 0|Accessible active organisational school records, eligible operation, missing operation|
|Staff total / active / expiring|3 / 2 / 1|Primary posting, eligible employment with no passed expiry, expiry inside inclusive horizon|
|Teaching / non-teaching classification|2 / 1|All primary staff, including expired|
|Qualifying active teachers|1|Teaching eligibility and current eligible employment and not expired|
|New group / subcategory|3 / 3|New three-level hierarchy, assigned group and leaf category|
|Qualification holders|1|Distinct people per award even with two courses|
|Learners / active|5 / 4|Current enrolment arrangements including one withdrawn status, then eligible statuses only|
|Class / education level / unplaced|3 / 3 / 2|Recorded placement, class level parent and missing placement|
|Gender / jurisdiction|5 / 5|Configured gender and nearest jurisdiction ancestor|
|Transfers|1 staff and 1 learner|Completed movement events within the window for people in the filtered population|
|Learners per teacher|4|4 eligible learners divided by 1 eligible teacher|

Secondary assignments do not enter the primary count. Classifications use reference IDs. Ratios divide aggregate eligible learners by aggregate eligible teachers, rounded to two decimal places. Zero teachers yields Unavailable. Missing access must not imply zero. A transfer count tracks events associated with the selected population, not net migration. Expiry counts are scheduled dates, not exits. Registration activity uses creation timestamps. The fixture inserts completed event rows to isolate counting. Workflow validation has separate RegistryTest and race coverage.

## Reporting dates
Select As of or an academic session or term with dates. A period alone uses its end or today if earlier. A supplied date must fall within the period. Placement session is an additional filter. Posting, appointment, enrolment and placement intervals include the start and exclude the end. Qualifications have year precision. Dated transfer lists include completed movements through the selected date, subject to current permission on both endpoints. The appointment register uses the applicable arrangement. Queries start from the permitted population. Staff and learner names are current identity fields.

For jurisdiction, current view, report and export permissions intersect the unit path reconstructed from unit_history. The first available baseline is used for earlier dates. Registered units with explicit registration entries are excluded before registration. Active access restrictions remain in force after a move or archival. Reference edits with recorded before-values can reconstruct earlier names and eligibility. Appointments retain snapshots. School classification and operation changes use the next recorded prior state in school_changes. Legacy missing revisions, historical archive and restore cycles, changed level parents and incomplete reference history cannot be fully reconstructed. Current active school scope excludes archived units. Do not interpret these reports as a census of inaccessible or previously archived schools.

## Test evidence
PhaseCTest test_counts_and_dates registers two staff and three learners then changes one posting and one enrolment. DEV-A1 must show two and three on 2025-05-05, then one and two currently. It compares directory and summary counts, group/category/work, gender, status and jurisdiction totals. The dated export loop reads both file types, including report dates, counts and selected IDs. See storage/app/private/dated-* for private samples. PhaseBTest also checks transfer visibility and report metadata. The tests do not visually inspect page layouts. The earlier Phase 5B report count was 19. Appointments and Staff by organisational unit bring the supported selections to 21.

## Open reconciliation
Manually compare filtered widgets and drill-downs for all roles. Current active scope, snapshots and missing historical attributes limit retrospective reporting. Validate independently across nested authority moves, archived schools, changing education parents and calendar boundaries. Do not infer a successful role or date combination from another one.

## Follow-up checks
test_school_versions changes operational status and classification, advances the test application clock, renames and archives the original classification, and verifies the earlier Excel grouping and operating count. Explicit application timestamps on Registry audit rows keep the time source aligned. test_scheduling verifies the old ancestor before execution, new ancestor after execution and denial of a former area's dated export. New unit registrations mark their creation event structurally. Older records without this marker use the earliest available history.
