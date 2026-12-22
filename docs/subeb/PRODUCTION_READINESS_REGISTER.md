# Production readiness gates

All remain open. Use synthetic records only.

| Gate | Required evidence |
|---|---|
| Identity and recovery | MFA, approved password delivery, recovery, suspension and break-glass tests |
| Platform | Supported PHP and MariaDB releases, dependency assessment, patch ownership, HTTPS and hardened secrets |
| Documents | Malware scanner, quarantine, access logging and confidential storage review |
| Continuity | Encrypted off-host backups, retention rules, recovery objectives, timed disaster recovery rehearsal |
| Privacy | Formal review of purposes, minimisation, children's records, retention, breach response and external processors |
| Independent assurance | Security assessment, role and scope review, sandboxed browser acceptance, load and failure tests |
| Operations | Worker supervision, alerting, capacity, log management, approved notification channels and recipient review |

Local checks confer no legal certification. No external delivery enabled.

## Phase 5C separation
This is the production gate only. Functional acceptance is tracked in 08 and 29. No production item is waived by a local test. Include worker monitoring, scheduled move backlog alerts, job contention testing and operating-system credential protection. Disable development-only synthetic utilities in production.

## Phases 6 to 14 additions
- The public `/verify/{handle}` endpoint needs rate limiting at the proxy as well as in the application, a final `APP_URL`, and monitoring for verification-check volume.
- Library and course media need a hosting decision, PHP upload limits, virus scanning, and storage capacity and backup sizing for video.
- `tools/operations-due.php` needs a daily scheduler with monitoring. `tools/structure-due.php` still needs to run every minute.
- Results release, CBT concurrency and intelligence queries need a load test at the agreed peak.
- Card handles and private files depend on the APP_KEY and storage backups. Include both in the encrypted off-host backup and key-custody plan.

## Phase 2 additions
- **Impersonation must be reviewed before production:** default role grants, the expiry policy, audit retention, the session log reviewers and the decision whether act mode is allowed at all. Consider requiring a second officer's approval for act mode.
- **`nsubeb:demo-seed` and `nsubeb:demo-passwords` must be disabled or removed in production.** Both refuse to run outside APP_ENV=local, and test seeding is allowed only on nsubebtest. Do not rely on that guard alone.
- **`tools/test-db.php`, `tools/db-probe.php` and `tools/phase5b-db.php` are development-only.** They read the root credential file.
- **Production test runs need their own isolated database.** The tests refuse any database other than nsubebtest.

## Phase 3A additions
- **Branding assets.** `/brand.css` and `/brand/asset/{id}` are public because the sign-in page needs them. Review cache headers and the storage backup for `storage/app/private/branding`.
- **The UI kit page** (`/ui-kit`, branding.manage at HQ) is a review tool. Keep it restricted or disable it in production.
- **Vendored assets need recorded owners for updates:** Inter 5.3.2 (OFL-1.1) and lucide-static 1.94.0 (ISC), with licence files in public/vendor.
- **Run a real browser and assistive-technology review** of the new shell. Automated tests check rendering and behaviour only.

## Phase 4A additions
- **Go-live step: run `php artisan nsubeb:sample-purge`** (first with `--dry-run`) to retire every sample-tagged person and their logins, then confirm the dashboard no longer shows the SAMPLE DATA notice. It refuses to run outside nsubebdev or nsubebtest, so for a production copy the step must be re-approved and the guard adapted by the owner. Real onboarding must never be tagged `sample`.
- **Confirm the 13 school names, codes and types with NSUBEB** before any real data is attached. All are marked "To be confirmed by NSUBEB" and use provisional codes.
- **Replace the branding text placeholder with the official logo** supplied by NSUBEB, through /configuration/branding.
- **Review the calendar lock matrix** and who holds `calendar.reopen` before the first real term.
- **ECCDE learning areas and grading** are provisional. NSUBEB must confirm them before ECCDE results are used.

## Marks entry and e-learning additions (20 December 2026)
- **AI reading of mark sheets and question papers sends pages to an outside company.** Mark sheets carry learners' names. NSUBEB must approve the company and the data agreement before `ai_marks_scan` is switched on. No real AI service has read a mark sheet yet.
- **Video storage (Bunny Stream) is a paid service** and needs the owner's approval. After the keys are in .env: switch on token authentication for the library, point its webhook to `/webhooks/video` on the public address, and try one upload. Nothing has been tested against the real service.
- **The server must allow the Bunny upload and player addresses** in its content security policy; `App\Http\Protect` adds them only when storage is set up.
- **Run a load test before a state-wide test.** Every answer is one small request.
- **Back up `storage/app/private/files`** with the database: question pictures, lesson files, evidence and mark sheets are there.
- **Ask NSUBEB to review the sample lessons and questions** or archive them before go-live. They are original but were not checked by a subject specialist.
