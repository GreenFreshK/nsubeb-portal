# Phase 5 registry architecture

Local development only. The application is Laravel 12 on the existing MariaDB driver. The Phase 5 verification instance uses storage/phase5-db on loopback 3387. Never run two instances on this port. The original storage/dev-db has unresolved Aria grant-table corruption. Keep it offline for separate recovery. The local development repair attempt reported dropping five db rows and four proxies_priv rows and an Aria log error. Original db and proxies_priv files were copied back after stopping the instance. The six .pre5 backup files in storage/app must remain private. SHA-256 hashes of all six restored files match the backups. Working grants have not been restored.

## Boundaries
Registry::units resolves active assignments and permission links before walking descendants with a recursive CTE. School codes identify units. Administrative LGEA and geographical LGA are separate keys. Headquarters controls structural changes. The five original kinds define protected jurisdiction semantics. Administrative unit subtypes use the org catalog tree. A change of reporting line records the officer, date, reason and parent in unit_history. This is current-scope authorisation. A later reorganisation does not reconstruct historical jurisdiction for analytics.

## Transactions
EducationAdmin owns HTTP authorisation, Education validates typed records, Sheets handles spreadsheets and RegistryView resolves layouts. All person writes use scoped requests. Secondary postings have a separate time-bounded table and never replace the primary assignment. The registry uses one people table with a protected kind discriminator. Permanent IDs have separate prefixes and independent ULIDs, protected by a unique index. An optional unique user link has no automatic role. Role changes use Manage access. Only private local recovery links are supported.

appointments, postings, enrolments and placements use a nullable current marker and a unique pair of person and current. Closing sets current to NULL and ends to the successor start, treated as exclusive. Historical placements retain enrolment and class keys. A same-day correction can result in a zero-length historical interval. Future changes require later processing. Do not use current school to identify historical attendance or results. Future modules should reference posting, enrolment or placement and retain unit IDs.

A transfer captures its workflow policy on request. Optional review, mandatory approval and receiving acknowledgement precede a single transaction closing the source and creating the destination. Approval requires both scopes and a different officer from the requester. Rejection and return for correction require comments. The requesting officer can correct a date and resubmit to the original stages. Receipt checks the destination. Stage decisions are audited. No automatic migration of permissions or guardian access.

## Deployment boundaries
Use only synthetic records. Keep private storage outside the web root. No identity cards, public token lookup, billing or external data processing. See reports 23 and 24 for limits.

## 5B architecture
Scope resolves policy along current unit parents. History intersects current permissions with historical ancestry and dated posting or enrolment. Intervals include the start and exclude the end. The first recorded relationship is the fallback before recorded changes. This cannot establish unknown earlier relationships. See 26 and 28.

## Phase 5C
See 10 for schema changes and 31 for temporal filters. The dedicated database remains MariaDB on loopback 3387. A separate scheduler runs php tools/structure-due.php. Locks and approval checks protect effective changes.
