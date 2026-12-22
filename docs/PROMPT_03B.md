PHASE 3B — KEMIS-quality look, directories, one-click impersonation, table exports.
Work only inside C:\xampp\htdocs\NSUBEB\NSUBEB\portal. Parent KEMIS folder is read-only.
DEADLINE: the system is demonstrated on Monday. Prioritise what users see and use.

STEP 0: Save this prompt unchanged as portal\docs\PROMPT_03B.md. Read the brief
(sections 34, 44, 45), PHASE3A_REPORT.md, AGENTS.md, CLAUDE.md. Open and study the four
reference screenshots in portal\docs\reference\kemis\ (01 to 04). These show the look the
owner expects. All earlier rules apply (nsubebtest only for tests, no destructive dev
commands, backup before migrations, no passwords in files, no CDN).

LICENCE RULE: KEMIS uses the commercial GRIYA theme. Do NOT copy its CSS, JS, images or
markup files. Recreate the LOOK with our own CSS on the Phase 3A token system. Reading
KEMIS Blade files to understand layout and spacing is fine.

PART A — Restyle the shell to match the screenshots (light and dark both)
1. Font: Poppins (OFL), vendored locally, replacing Inter for UI text.
2. Page background a soft blue-grey; sidebar the same soft tone, no hard border; content
   in white cards with ~16px radius and soft shadow. Dark mode: equivalent dark tones.
3. Sidebar: logo top-left with the hamburger to its right; items = icon + label + chevron;
   ACTIVE item has a primary-colour bar on the left edge and primary text; submenus show
   dash bullets; user card at the bottom with sign-out icon; small footer (board short name,
   copyright year, system name). Keep Phase 3A rail/drawer behaviour.
4. Top bar on the page background (not a solid bar): white pill search with shadow;
   on the right: theme toggle (moon/sun), notification bell with a count badge ONLY if real
   notices exist (never fake counts; no mail/chat icons unless those features exist);
   user name bold with email/role underneath and a rounded-square avatar (initials if no photo).
5. Breadcrumb inside a white rounded card: "Dashboard / <Page>" with the current page in primary.
6. Impersonation banner: full-width orange gradient bar at the very top, warning icon,
   "IMPERSONATION MODE: Viewing as [UNIT OR PERSON pill]", mode and expiry, and a white
   button "Exit & Return to <actor unit short name>". Matches screenshot 02.
7. Default Demo State primary colour: a KEMIS-like blue. Branding still overrides it.
8. Components to match the screenshots and add to /ui-kit:
   - Stat card (screenshot 01): white card, large soft tinted circle with outline icon on the
     left, small uppercase grey label, large figure, optional sub-line (e.g. "58 Male • 66 Female").
   - Gradient stat tile (screenshot 03): solid gradient tile, white uppercase label, big figure.
     Palette tokens: purple, green, orange, blue, pink.
   - Hero banner (screenshot 02): blue-to-purple gradient, rounded logo tile, unit name large,
     bold, uppercase, location line with pin icon, pill chips.
   - Filter card (screenshot 03): funnel icon + title, fields in a row, search input with
     attached primary button, grey "Clear filters" button.
   - Split button with dropdown items that have an icon, title and subtitle (screenshot 03).
   - Data table (screenshots 01, 03): bold header row, row number in primary (#01),
     entity cell = round logo/photo + bold name + grey sub-line with small icons,
     count pill (primary, with people icon), status pill (green Active with check /
     grey Inactive), square rounded action buttons: blue eye, lilac info, purple more-menu.
   - Bulk entry grid (screenshot 04) — style only now; behaviour arrives in Phase 5:
     dark navy header, inline inputs, Filled/Empty/Total chips, +10/+20 rows, Clear empty,
     red outline Reset all, info alert explaining Excel paste.
9. Re-apply this look to EVERY admin page from Phase 3A. Pages must look consistent; list
   any page that still looks old and why.

PART B — Directories and dashboards (live, scoped data only, never fabricated)
1. HQ "Schools management" (screenshot 01): stat cards Total schools / Active / Inactive or
   closed / Total learners; card "Schools directory" with status dropdown, LGEA filter, search
   by name, code or location; table: #, school (logo or initials, name, code, LGEA,
   community/address), Learners pill, Staff count, Status pill, Actions (eye = enter school,
   info = school profile, more = edit / view staff / view learners). Paginated.
2. HQ "LGEA offices": same pattern; eye = enter LGEA. LGEA users get the same schools
   directory limited to their own schools.
3. School dashboard (screenshot 02): hero banner (school name, location, chips: LGEA,
   school type/ownership, current session), then cards: Total enrolment (with male/female
   sub-line), Staff strength (teaching / non-teaching), Classes and arms ("Available after
   academic setup" until Phase 4 data exists), plus quick links.
4. HQ and LGEA dashboards restyled with stat cards and a schools-by-LGEA summary table.
5. School learner directory (screenshot 03): gradient tiles Total / Active / Inactive / Male
   / Female; filter card (session, class, status, name or learner ID); table with photo,
   name, class sub-line, learner ID chip, gender pill, status pill, action icons (view, edit,
   card, impersonate if eligible); split button "Admit learner" with Single admission
   (existing form) and Bulk admission (existing import page for now). Same pattern for
   the staff directory (designation, work type, employment status).

PART C — One-click impersonation (keep every Phase 2 safeguard)
1. The eye button on an LGEA, school, staff or learner row opens a small modal:
   "Enter <name> as <target user>" where the target is chosen automatically: for a unit, the
   active office user with the widest scope at that unit (prefer School administrator /
   Head teacher holders; never by role name — by permission breadth); a dropdown lets HQ
   pick another office user. If the unit has no office user, say so in the modal.
2. Reason: a dropdown of reasons stored as catalog data (seed: Support, Data verification,
   Supervision, Training, Demonstration, Other); "Other" requires free text. This satisfies
   the reason rule.
3. Mode toggle View / Act. The DEFAULT mode is a policy in Configuration Centre
   (seed default: act). Act mode still blocks every Phase 2 protected action.
4. One click "Enter" starts the session and lands on the target's dashboard. "Exit & Return"
   lands back on the directory page the actor came from.
5. Server-side eligibility exactly as Phase 2; the button only appears when eligible.

PART D — Table exports (first part of the reporting toolkit)
1. Build App\Reports core: a report definition (key, title, permission, filters, columns,
   scoped query) producing one ReportResult (rows, totals, filters, generated_at in
   Africa/Lagos, generated_by + on_behalf_of, data fingerprint). Charts, saved presets
   and queued exports come in Phase 6 — design for them, do not build them now.
2. Outputs from the same ReportResult: PDF (dompdf, A4, landscape when wide, branding header,
   title, filters, date, by whom, page numbers, fingerprint footer), Excel (title and filter
   block, typed numbers, bold totals row, frozen header, auto widths, fingerprint cell), CSV.
3. Export buttons (PDF / Excel / CSV) on: schools directory, LGEA offices, learner
   directory, staff directory. Permission reports.export; every export audited.

PART E — Demo data for the look
Extend nsubeb:demo-seed (idempotent): a generated initials-logo for each demo school,
community/address for each school, ownership and type, the reason catalog, a few more
synthetic learners and staff per school (enough to fill a page; fixed known counts written
to portal\docs\DEMO_STATE_EXPECTED.md), with balanced genders and some inactive records.
No real names of people or schools.

PART F — Tests (business outcomes)
- Eye-button flow: HQ enters DEMO-DPS in one request with a catalog reason; target chosen
  is the widest-scope office user; dn.admin can enter DEMO-DPS but has no button for DEMO-SCP
  and is refused by direct POST; Exit returns to the originating page; audit has both ids.
- Default mode follows the policy; act mode still blocks password change and result release.
- Directory counts equal DEMO_STATE_EXPECTED.md; LGEA directory excludes other LGEAs.
- Exports: Excel cell values == ReportResult rows; PDF and Excel fingerprints == screen;
  export without reports.export refused.
- Full suite on nsubebtest, exact numbers; nothing previously passing may fail.

PART G — Leave it ready for me
Run nsubeb:demo-seed on nsubebdev; make sure the 3387 database and the 8013 server are
running; do NOT run nsubeb:demo-passwords. Generate sample exports of each directory into
portal\storage\review\phase3b\. Update AGENTS.md, CLAUDE.md, HANDOVER_CURRENT.md,
DELIVERY_CHECKPOINT.md, CONFIGURATION_REGISTER.md.

OUTPUT: portal\docs\PHASE3B_REPORT.md, max 1,000 words:
1 What was restyled (and anything still old) 2 Components added 3 Directories and dashboards
4 Impersonation flow as implemented 5 Export core design 6 Demo data added (counts)
7 Tests (names, pass/fail) and full-suite result (exact) 8 Deviations 9 Browser check steps
for hq.admin, dn.admin, dps.head and learner1, naming exact pages and what each should show,
including entering a school with the eye button and returning.
Print the full report in your reply. Do not claim anything you did not run.
