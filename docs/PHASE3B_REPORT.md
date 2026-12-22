# Phase 3B report: KEMIS look, directories, one-click impersonation, reporting core

18 December 2026. Synthetic data only.

## 1. Summary
- **Look.** The shell matches the KEMIS reference, in our own CSS (no GRIYA files).
- **Directories.** New live, scoped directories for schools, LGEA offices, learners and staff.
- **One-click entry.** Entering a unit takes one click, with every Phase 2 safeguard kept.
- **Reporting core.** One result feeds the screen, PDF, Excel and CSV, all carrying the same fingerprint.

## 2. Look (Part A)
- **Fonts and icons.** Poppins (OFL) is vendored, and 13 Lucide icons were added.
- **Surfaces.** A soft blue-grey page and sidebar with white 16px cards, in light and dark.
- **Sidebar.** Hamburger beside the logo, a left bar on the active item, dash sub-bullets, a user card with sign-out, and a footer.
- **Top bar.** Pill search, moon/sun theme menu, a bell only for real notices, the user's name with their unit, and a square avatar.
- **Breadcrumb card.** Reads "Dashboard / Page".
- **Impersonation banner.** Orange: "IMPERSONATION MODE: Viewing as [pill]", the mode and expiry, and "Exit & Return to <home unit>".
- **Colour.** The default primary is #2563eb. Demo State branding v2 is published in blue; v1 (green) is superseded.
- **/ui-kit additions.** Tinted stat cards, gradient tiles, hero, filter card, split button, directory cells and pills, action buttons and the bulk grid (style only).
- **Still old inside the new shell.** The bodies of the registry pages, Configuration Centre, the operations modules and the impersonation log.

## 3. Directories and dashboards (Part B)
- **/schools.** Stats for total, active, inactive or closed, and learners. Filters for status, LGEA and search. The table is paginated with eye (enter), info (profile) and more (edit, staff, learners) actions.
- **/lgeas.** LGEA offices with live counts. LGEA users see only their own.
- **/learners and /staff.** Gradient tiles, a filter card and pill rows. The split button "Admit learner" offers Single (the existing form) and Bulk (the existing import).
- **School dashboard.** A hero, enrolment with a male/female line, staff with a teaching/non-teaching line, "Classes and arms: Available after academic setup", and quick links.
- **HQ and LGEA dashboards.** Add "Schools by LGEA".

## 4. One-click impersonation (Part C)
- **Target.** The eye opens a modal. The target is the active office user with the most distinct permissions at the unit, never chosen by role name. HQ can choose another user, and the modal says when a unit has none.
- **Reason.** Taken from the `impersonation_reason` catalog. "Other" needs text.
- **Mode.** The default comes from policy `impersonation_default_mode`, seeded as act.
- **Landing and exit.** Enter lands on the target's dashboard. Exit returns to the originating page, accepting same-site paths only.
- **Safeguards.** `Impersonation::refusal` and the gate are unchanged.

## 5. Reporting core (Part D)
- **Definition.** `App\Reports\Definition` (key, title, permission, filters, columns, scoped query) produces a `ReportResult`. The result holds rows, totals, filters, the Africa/Lagos time, generated-by and on-behalf-of, and a fingerprint of the data.
- **PDF.** A4, landscape when wide, with brand header, filters, page numbers and the fingerprint footer.
- **Excel.** Title and filter block, typed numbers, bold totals, frozen header, auto widths and a fingerprint cell.
- **CSV.** Formula-safe.
- **Access and audit.** Exports need `reports.export` over every unit in the result, and each export is audited.
- **Not built yet.** Charts, presets and queued exports. Results are capped at 5,000 rows.

## 6. Demo State (Part E)
- **Learners.** 84 in total (78 open, 6 withdrawn), balanced by gender.
- **Staff.** 32 (6 non-teaching, 2 inactive).
- **Other seeded data.** Addresses, ownership and the reason catalog.
- **Names and logos.** Given names are NATO words, so there are no real names. School logos are drawn from initials; no image files are stored.
- **Expected counts.** In docs/DEMO_STATE_EXPECTED.md.

## 7. Checks actually run
- **New tests.** tests/Phase3BTest.php has six tests:
  - The eye flow: widest-breadth target, audit with both ids, and the return.
  - The reason rules.
  - dn.admin scope and a refused direct POST.
  - The policy default and the act-mode blocks.
  - Counts against the expected file.
  - Excel, PDF and CSV exports against the screen, and refusal without the permission.
- **Updated tests.** ShellTest, ImpersonationTest and DemoStateTest, for the new wording and counts.
- **Full suite.** 80 tests, 2,298 assertions, OK on nsubebtest. The dev audit AUTO_INCREMENT was 147153 before and after.
- **Incident.** I ran the demo seed directly on nsubebtest, which polluted its base and failed FoundationTest. I rebuilt nsubebtest from the Phase 2 pre-demo dump, migrated and seeded it. Phase3BTest now seeds inside its own transaction.
- **Dev database.**
  - Backup: storage/app/private/restore5bfa3fb725b6.sql (93 of 93 checksums). No migration was needed.
  - Seeding: `db:seed --force` ran, then the demo seed twice with identical output.
- **Services.** 3387 and 8013 are listening, and /login returns 200.
- **Sample exports.** 15 files in storage/review/phase3b.
- **Not run.** A browser walk-through, screenshots, and nsubeb:demo-passwords.

## 8. Browser steps for the owner
Run `php artisan nsubeb:demo-passwords` first, then open http://127.0.0.1:8013/login.
1. **hq.admin.**
   - Schools management should show 5 schools and 78 learners.
   - On Demonstration Primary School, click the eye, choose "Support" and Enter. You land on the DPS dashboard with the orange bar.
   - Click "Exit & Return to DEMO SUBEB". You should be back on /schools.
   - Try PDF, Excel and CSV, and compare each fingerprint with the screen.
2. **dn.admin.** /schools should list 3 schools, with no South schools and no Office-user dropdown. /lgeas should show Demo North only.
3. **dps.head.** The dashboard hero should show staff strength 8. /learners should show tiles 24/22/2/12/12, and Admit learner should offer Single and Bulk.
4. **learner1.** The menu and dashboard should be unchanged, with no directory access.

## 9. Open items
- The owner's visual sign-off.
- Restyling the remaining page bodies.
- Charts, presets and queued exports.
- Stored school logos.
- The client's official report formats.
