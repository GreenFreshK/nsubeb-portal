# Phase 2 report: safety rails, impersonation, Demo State v1

17 December 2026. Every figure below comes from a command run in this phase.

## 1. Test database and proof dev is untouched
- `tools/test-db.php create` made `nsubebtest` on 3387 and mirrored the dev grants. `refresh` copied dev: **92 of 92 checksums match**.
- `config/database.php` reads `DB_HOST`, `DB_PORT`, `DB_DATABASE` and `DB_USERNAME` from the environment. The defaults are unchanged, so dev still uses `nsubebdev` as `registry_app`.
- `phpunit.xml` forces `DB_DATABASE=nsubebtest`. All six test guards refuse any other database.
- **Proof.** `audit_events` AUTO_INCREMENT is not reset by rollbacks, so it shows any write.

| Full run | nsubebdev before/after | nsubebtest before/after |
|---|---|---|
| Baseline | 147003 / 147003 | 147003 / 148032 |
| Final | 147145 / 147145 | 148346 / 149541 |

Between the two runs dev changed only through its migration and the demo seed.

## 2. New baseline
**61 tests, 1757 assertions, 0 failures** on nsubebtest. This matches the expected figures.

## 3. Migration tool fix
- **Cause.** `Artisan::call` throws on failure. The exception escaped `exit()`, Laravel's handler printed it, and PHP exited 0.
- **Fix.** `tools/phase5b-db.php migrate` accepts only nsubebdev or nsubebtest. It catches failures (exit 1) and runs `migrate:status`, exiting 1 if anything is pending. `tools/verify-install.php` now also catches failures.
- **Proof** with a temporary failing migration, run on nsubebtest only:
```
OLD TOOL exit code: 0
FIXED TOOL exit code: 1   Migration FAILED on nsubebtest: RuntimeException: Deliberate Phase 2 migration failure
Other database exit code: 2
```
The file was deleted. Both databases show 21 Ran and none pending.

## 4. Impersonation: files, tables, permissions
- **New:** `app/Impersonation.php`, `app/Http/ImpersonationGate.php`, `app/ImpersonationBlocked.php`, three views, and `/account` (signed-in password change).
- **Changed:** `Registry::audit`, `bootstrap/app.php`, the layout banner, unit and profile buttons, grouped permissions in /access, `routes/operations.php`, `Ops.php`, `OperationsSeeder.php` and `OperationsHub.php`.
- **Migration** `2026_12_22_000001_impersonation`: the `impersonation_sessions` table and the `audit_events.on_behalf_of` column.
- **Permissions:** `impersonate.view` and `impersonate.act`, granted to the platform, HQ administrator and LGEA administrator roles.
- **Policy:** `impersonation_minutes`, default 60.

## 5. Eligibility rules
- The actor is active, not already impersonating, and holds the permission for the mode.
- The target is not the actor, is active, and holds neither the platform role nor access-manage.
- The target's scope must be non-empty and inside the actor's scope for that mode. The target's scope means its assigned units and their descendants, plus its current enrolment or posting.
- A target that can itself impersonate is reachable only from strictly above.
- Eligibility is rechecked on every request.

## 6. Blocked actions
`Impersonation::guard()` throws a 403. The gate audits the attempt after any rollback.
- **Credentials and access:** `Account::password`, `EducationAdmin::save` (account), `Directory::change`, `Impersonation::start`.
- **Results:** `Results::actApprove`, `actReturn`, `actRelease`, `actRevise`.
- **Definitions and schemes:** `Ops::transition` (card design, scheme and checklist publish), `Curriculum::save` (publish).
- **Teaching:** `Lessons::actReview`, `actDiaryReview`.
- **Store:** `Store::actDecide`, `actAcknowledge`, `actAccept`.
- **Attendance:** `Attendance::decide`, `leave_decision`.
- **Inspection:** `Inspection::actReview`, `actUpdate` (verify).
- **Structure and transfers:** `PlannedMove::change`, `EducationAdmin::move`.
- **Publishing:** `ELibrary::save`, `ELearning::save`, `Publishing::transition`.

View mode refuses every non-GET request except stop.

## 7. Demo State
- **Seeded:** DEMO-HQ with an EMIS department, DEMO-DN, DEMO-DS and the five schools with their school levels. Four new roles were created as data. 13 staff were posted and 3 learners enrolled at DEMO-DPS.
- **Counts:** identical after the second run on nsubebdev.

| units | school_levels | users | assignments | people | postings | enrolments | audit_events |
|---|---|---|---|---|---|---|---|
| 9 | 6 | 21 | 26 | 16 | 13 | 3 | 16640 |

- **Accounts** (all `@demo.nsubeb.invalid`):
  - Office: hq.admin, hq.emis, dn.admin, ds.admin, dn.officer.
  - Demonstration Primary School: dps.head, dps.ict, dps.exam, dps.teacher1, dps.teacher2.
  - Other schools: nmp, jsn, scp and sbs, each with .head and .teacher.
  - Learners: learner1, learner2, learner3.
- **Passwords.** `nsubeb:demo-passwords` printed 21 rows, which were discarded unread. It refused nsubebtest with exit 1.

## 8. Tests added (all pass)
- **ImpersonationTest:**
  - test_eligibility_follows_jurisdiction_not_role_names
  - test_view_mode_start_banner_scope_block_stop_and_log
  - test_act_mode_allows_edits_but_blocks_protected_actions
  - test_expiry_lgea_limits_and_learner_target
- **DemoStateTest:**
  - test_demo_seed_creates_expected_state_idempotently
  - test_demo_passwords_refuses_outside_local_dev

## 9. Full suite after the phase
**67 tests, 1887 assertions, 0 failures** on nsubebtest.

## 10. Deviations and gaps
1. **Peer rule.** The prompt bars targets holding `impersonate.*`, but also requires HQ to impersonate an LGEA administrator, who holds it. I allowed that only from strictly above.
2. **Added refusals.** Targets with no units are refused, and act mode uses the actor's act scope.
3. **Seeding under testing.** `nsubeb:demo-seed` also runs under APP_ENV=testing, but only on nsubebtest.
4. **Accounts start active.** Demo accounts are created active with unusable random passwords, because the seeding officer must be active.
5. **Direct writes.** The DEMO-HQ root and the account links are written directly. No service creates a root, and the account action needs root access-manage.
6. **Heads hold two roles:** Head Teacher and School Administrator.
7. **Waiting for Phase 4:** SCP's "Primary 1 to 3 only" offering and the teacher class and subject assignments need arms.
8. **Password audit.** `nsubeb:demo-passwords` audits a count only.
9. **Not browser-verified.**

## 11. Browser check steps (roadmap Step 2)
Run `php artisan nsubeb:demo-seed` and `php artisan nsubeb:demo-passwords`, then open http://127.0.0.1:8013/login.
1. **hq.admin:** both LGEAs and all 5 schools are listed.
2. **hq.admin:** open LGEA Demo North. Under Office users, give a reason and press View as for dn.admin. The banner shows Demo North schools only.
3. Save any form, for example Templates and notices preferences. View-only is refused. Press Return to my account.
4. **hq.admin:** Staff directory, then dps.teacher1, then Act as. On My account, a password change is refused. Return.
5. **hq.admin:** a learner, then View as. Only that learner's pages work. Return.
6. **dn.admin:** Demonstration Primary offers View as for dps.head. South Community Primary is Not Found.
7. **dn.admin:** typing a Demo South school's /units/{id} URL gives Not Found.
8. **dps.head:** no impersonation section appears.
9. **hq.admin:** Operations, then Impersonation log, shows every session with reasons and blocked attempts.
