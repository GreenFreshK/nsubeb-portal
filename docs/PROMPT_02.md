You are working in C:\xampp\htdocs\NSUBEB\NSUBEB\portal. This is PHASE 2.
All work, documents and reports live inside portal/. The parent folder (original KEMIS)
is a READ-ONLY reference: never modify anything outside portal/.
Read portal/docs/NSUBEB_ARCHITECTURE_BRIEF.md in full, especially sections 44 and 45.
Read portal/docs/PHASE1_AUDIT_FULL.md and portal/docs/NSUBEB_PROMPT_ROADMAP.md.
Read portal AGENTS.md and CLAUDE.md.

Rules: do not run migrate:fresh, db:wipe or any destructive command against nsubebdev.
Do not touch the KEMIS database (port 3306). Take a backup of nsubebdev before any
migration and record its path. Do not copy KEMIS impersonation code. Never write a
password into any file, document, log or report.

PART A — Isolated test database (do this first)
1. On the existing MariaDB at 127.0.0.1:3387, create database nsubebtest.
2. Make config/database.php read host/port/database/user from env with the current
   values as defaults (dev behaviour must not change).
3. Populate nsubebtest from nsubebdev (mysqldump | mysql; the dev data is synthetic).
4. Point phpunit.xml at nsubebtest via <env> entries. Update every test setUp guard so
   tests REFUSE to run unless the database is nsubebtest. Prove dev is no longer touched
   (e.g. count audit_events in dev before and after a full run).
5. Run the full suite on nsubebtest. Report exact tests/assertions/failures.
   This is the new baseline. Expected: 61 tests, 1757 assertions; explain any difference.

PART B — Migration tool false success
1. Fix tools/phase5b-db.php (and any similar tool) so a failed migration exits non-zero.
   Catch the exception explicitly, print it, exit 1. After a successful run, run
   migrate:status and exit non-zero if any migration is pending.
2. Prove it: add a deliberately failing temporary migration, run the tool against
   nsubebtest only, show the non-zero exit code, then delete the temporary migration and
   confirm migrate:status is clean on both databases.

PART C — Impersonation (brief section 44)
Design it on the existing RBAC: permissions, assignments, Registry::units. No role-name checks.
1. New permission codes, seeded and grouped in /access:
   impersonate.view (read-only impersonation) and impersonate.act (actions allowed).
   Grant both to the HQ administrator role and to the LGEA administrator role by default
   (seed only; editable afterwards).
2. Eligibility, enforced server-side in one service class (e.g. App\Impersonation):
   - Actor holds impersonate.view or impersonate.act at some unit.
   - Target is a user (staff or learner via people.user_id, or an office user via assignments).
   - Target's scope (every unit in Registry::units(target) for ANY permission, plus the
     unit of a learner's current enrolment) is a subset of Registry::units(actor, 'impersonate.view').
   - Target is not the actor, not inactive, not platform-super-administrator, and does
     not hold impersonate.* or access-manage anywhere.
   - No nested impersonation.
   This means an LGEA cannot impersonate an HQ officer or another LGEA, and HQ can
   impersonate anyone below it.
3. Flow:
   - Start: POST with CSRF, target user id, mode (view|act), mandatory reason (min 10 chars).
     Regenerate the session id. Store original user id, target, mode, reason, start time and
     expiry (configurable policy via the existing Ops::POLICIES / Configuration Centre,
     default 60 minutes) in a new impersonation_sessions table.
   - Middleware on every authenticated request: if expired or the session row was ended,
     end impersonation automatically and return the actor to their own account.
   - View mode: block all non-GET/HEAD requests (except the stop route) with a clear message.
   - Act mode, always blocked: password/credential change, account changes, /access
     changes, starting impersonation, and every approve/publish/release/decide transition
     (results release, scheme/definition publish, lesson/diary review, requisition approval,
     corrections, leave, inspection review, card design publish, planned-move approval).
     Implement as one central guard that those code paths call, not scattered checks.
   - Stop: POST route; regenerate session; restore actor; close the row.
4. Audit: add an on_behalf_of (nullable user id) column to audit_events via a safe
   additive migration. While impersonating, actor_id = real user, on_behalf_of = target,
   for every audited action. Log start, stop, expiry and every blocked attempt.
5. UI:
   - A persistent banner on every page while impersonating: "You are viewing as
     <name> (<unit>) — <mode> — expires HH:MM — [Return to my account]".
   - "View as" / "Act as" buttons on LGEA, school, staff and learner pages, shown only
     when the service says eligible (but enforcement stays server-side).
   - For an LGEA or school target, list that unit's office users to choose from; if none
     exist, say so clearly instead of failing.
   - An HQ page listing impersonation sessions with filters and the actions taken in each.
6. Tests (business outcomes, not HTTP 200 only):
   HQ→LGEA user, HQ→school staff, HQ→learner succeed; LGEA A→school in A succeeds;
   LGEA A→school in B, LGEA→HQ officer, school staff→anyone, learner→anyone fail;
   GET start is rejected; missing reason rejected; view mode blocks a POST;
   act mode allows a normal edit but blocks password change, /access change, nested
   impersonation, and result release; expiry returns to actor; audit rows carry both ids;
   target data outside the impersonated user's own scope stays invisible.

PART D — Demo State v1 (brief section 45)
1. Create artisan command nsubeb:demo-seed. It must be idempotent, touch only demo-tagged
   records, and refuse to run unless APP_ENV=local and the database is nsubebdev or nsubebtest.
   Reuse the portal's existing services (Education::register, assignments, units) so demo
   data goes through the same rules as real data. Do not insert raw rows that bypass them.
2. Seed for this phase:
   - Units DEMO-HQ (with an EMIS department), LGEAs DEMO-DN and DEMO-DS, and the five
     schools in section 45 under the correct LGEAs, with school_levels set per the table.
   - All office and staff accounts in section 45 (emails <name>@demo.nsubeb.invalid),
     with roles assigned at the correct units using existing roles where they fit. If a
     needed role does not exist (e.g. LGEA monitoring officer, Examination officer), create
     it as data with appropriate permissions, never as code.
   - Staff people records with postings to their schools.
   - Three demo learners enrolled at Demonstration Primary School with linked user accounts
     (temporary emails are acceptable in this phase; learner ID login arrives in Phase 5).
3. Create artisan command nsubeb:demo-passwords. It sets new random passwords
   (16+ chars, CSPRNG) for demo accounts only, activates them, and prints a table of
   login identifier, role, unit and password to the terminal once. It writes nothing to disk
   or logs, and refuses outside APP_ENV=local or any database other than nsubebdev.
4. Run demo-seed twice on nsubebdev and show the row counts are identical after the second run.
5. Add a test that runs demo-seed on nsubebtest and checks the expected units, accounts and
   scopes exist (for example dn.admin's scope contains DEMO-DPS, DEMO-NMP, DEMO-JSN only).

PART E — Documentation
Update AGENTS.md, CLAUDE.md, HANDOVER_CURRENT.md, DELIVERY_CHECKPOINT.md,
CONFIGURATION_REGISTER.md (new policy, new permissions, new roles) and
PRODUCTION_READINESS_REGISTER.md (impersonation and demo commands must be reviewed or
disabled before production).
Record in AGENTS.md and CLAUDE.md:
- "All work happens inside portal/. The brief, roadmap and phase reports live in
  portal/docs/. The parent KEMIS folder is a read-only reference."
- "Tests run only on nsubebtest. Never on nsubebdev."
- "Every phase extends nsubeb:demo-seed so the owner can log in and verify the phase."

OUTPUT
Write portal/docs/PHASE2_REPORT.md, max 1,000 words:
1. Test database setup and proof dev is untouched
2. New baseline numbers (exact)
3. Migration tool fix and proof (exit codes shown)
4. Impersonation: files changed, tables/columns added, permissions added
5. Eligibility rules as implemented
6. Blocked actions list as implemented (file + method for each guard call)
7. Demo State: what was seeded, row counts, idempotency proof, account list (no passwords)
8. Tests added: names and pass/fail
9. Full-suite result after the phase (exact)
10. Anything not done or deviating from this prompt, and why
11. Browser check steps matching "Step 2" in NSUBEB_PROMPT_ROADMAP.md
Print the full report in your reply. Do not claim anything you did not run.
