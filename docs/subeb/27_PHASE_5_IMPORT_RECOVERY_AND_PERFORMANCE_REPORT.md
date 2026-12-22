# Phase 5B import recovery and performance

Windows local PHP 8.2.12, XAMPP MariaDB 10.4.32 on loopback 3387. Synthetic learner XLSX, tools/bulk-benchmark.php, PHP memory limit 512 MiB. Controller and queue steps in CLI. Single samples under varying load and code revisions including validation lookup reuse. No network, browser or idle worker delay included.

| Rows committed | Preview seconds | Execution seconds | PHP peak MiB |
|---|---:|---:|---:|
|100|17.481|5.506|50|
|1000|32.323|30.914|54|
|5000|154.687|152.196|84|
|10000|207.633|209.422|124|

Source storage/b-benchmark.txt. Parsing still loads the workbook into memory. Preview validation can hold a long rollback transaction. Confirmed large jobs commit at most 100 rows with progress, audit and completion state in one transaction. Earlier commits survive a later error. Failures indicate detected errors, not a count of all unprocessed rows. Payload is encrypted and cleared on completion, cancellation or worker expiry sweep.

PhaseBTest test_recovery uses controlled exceptions during preview, start, row, transaction and final status. Repeated confirmation rejected. Revoking assignments after 100 rows blocked row 101. Restoring access and retrying committed exactly 101 total. tools/overlap.php competing for five admissions produced five people, one completed batch and one failure with zero progress. No forced OS crash or power-loss test. Revalidate active references and column definitions on execution. A change requiring a new template needs a new workbook excluding committed rows.

Run php tools/import-worker.php in portal or append --drain for one sweep until idle. Stop between jobs with Ctrl+C and restart the same command. Monitor the owner progress page /imports/{id}, errors, age and audit events. Retry after correcting access or data. Repeated validation exceptions stop for manual retry. Cancel stops remaining work. Before production supervise workers, alarm on expired and stalled work, tune memory, test process termination and protect backup retention.

## Volume and concurrency
tools/registry-benchmark.php transaction rolled back, up to 1000 synthetic school units. Timings in storage/b-volume.txt include pre-existing records.

| Added / total in distribution | Page ms | Search ms | Distribution ms |
|---|---:|---:|---:|
|20000 staff / 20024|173.52|131.58|69.01|
|100000 learners / 116138|2254.2|299.69|203.67|

Learner page latency exceeded the prior 1647 ms baseline. Dataset and environment differ. Profile query plans before deployment. Two four-process waves in tools/phase5b-race scripts exercised staff and learner creation, dashboards, structure writes and simultaneous transfer requests. A duplicate-key exception during competing requests led to a locking pending-request read. Reruns accepted one request per person and rejected three. See storage/race-fixed.txt. No recurrence of the prior registration deadlock observed in those waves. These are local engineering samples only.
