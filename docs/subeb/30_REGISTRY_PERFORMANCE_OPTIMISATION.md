# Registry performance, Phase 5C

## Comparable runs
Windows, PHP CLI 8.2.12, dedicated MariaDB 10.4.32 loopback 3387, Laravel DML account. Run php -d memory_limit=512M tools/c-bench.php N from portal for each N below in isolation. Synthetic XLSX, same columns, one school, new admissions. PHP query listener, timing from controller upload to preview, then confirmation through queue steps. Includes parsing, permission and row checks, audit writes and batch state changes. Excludes generation, browser latency, worker startup, polling delays and final durable commit. The harness wraps the run in a rollback transaction. It consumes sequence values. Query counts cover both stages together. Primary evidence in storage/c-before.txt and storage/c-serial.txt.

| Rows | Preview seconds before / after | Execution seconds before / after | SQL statements before / after | Peak MiB before / after |
|---:|---:|---:|---:|---:|
|100|0.676 / 0.333|0.265 / 0.182|1641 / 870|50 / 50|
|1000|3.463 / 3.245|3.952 / 2.489|16171 / 8309|54 / 54|
|5000|19.053 / 10.777|18.746 / 15.827|80691 / 41269|84 / 84|
|10000|36.212 / 22.353|44.157 / 33.552|161341 / 82469|122 / 122|

Prior Phase 5 and 5B samples used different data, timings and transaction conditions. These runs do not identify a single cause for the older 100-row variation. The 5C baseline itself took under a second for 100. Machine load, warm caches and transaction boundaries matter. A separate overlapping 5000-row trial lost its outer test transaction and the harness failed trying to read the missing batch. Cause unconfirmed. Its isolated repeat took 11.613 and 11.958 seconds. The table uses the complete sequential run. Do not overlap rollback benchmarks with migrations or other tests.

## Changes and remaining costs
The 100-row baseline recorded 200 school fetches, 200 enrolment classification lookups and 200 person reloads. Memoise school and active-status lookups within an import operation. Rebuild each worker chunk's authorisation and policy state. Append the first enrolment on the newly inserted identity directly. Existing-person history retains its lock and closure checks. Keep admission checks, database uniqueness, individual identity creation and audit entries. Owner review checks each distinct unit once. Large validation and execution use the persistent queue. Initial XLSX parsing still occurs in the upload request. Workbook memory and the long preview rollback transaction remain constraints. Test HTTP upload timeouts and multi-worker contention independently. Persisted completion evidence for earlier runs is in report 27.

## Listing
tools/registry-benchmark.php adds up to 1000 schools, 20000 staff and 100000 learners and rolls back. storage/c-volume-before.txt and storage/c-index.txt compare 116138 learner rows including existing records. The initial 20-row query took 1781.96 ms. Ordering by component fields alone took 1553.10 ms. EXPLAIN showed a temporary table and filesort starting from the recursive scope. The indexed HQ learner query took 15.67 ms. Later sequential sample storage/c-serial-volume.txt at 116146 rows took 22.79 ms, search 294.30 ms and distribution 224.00 ms. Earlier search and distribution were 269.25 and 199.89 ms. No general speedup claimed for those operations.

The directory_order index covers kind, archive flag, surname, first name and ID. HQ ordered pages use MariaDB STRAIGHT_JOIN and FORCE INDEX to walk names first and join current enrolment and placement by unique keys. Local roles retain optimiser choice. No guardian or document join is needed. Directory uses simple pagination. Separate dashboard aggregates, role resolution, filters and rendering add time beyond the measured page. Selective HQ filters and deep pagination need further profiling. These numbers describe local SQL and PHP work only. No load or production throughput guarantee.
