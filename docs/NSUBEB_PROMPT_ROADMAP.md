# NSUBEB EMIS: Prompt Roadmap

How we work: I write a prompt → you paste it into Claude Code (VS Code) → it writes a report
→ you paste the report back to me → you log in and run the acceptance checks below →
you tell me what met your expectations and what did not → I write the next prompt.

Do not start the next prompt until the current phase passes its checks.

All project files live in `C:\xampp\htdocs\NSUBEB\NSUBEB\portal`. Open that folder in VS Code.
The brief, this roadmap, the prompts and every phase report go in `portal\docs\`.

Before every login session, run in `portal/`:
```
php artisan nsubeb:demo-seed
php artisan nsubeb:demo-passwords
```
The second command prints fresh passwords for the demo accounts in the terminal only.
Copy them from there. They are never saved to a file.

---

## Step 1: Audit (read-only). DONE
Result: the portal's engine is sound (scoping, RBAC, history, frozen results, server-side CBT key).
Gaps: arms, class-subject approvals, learner ID login, bulk accounts, impersonation,
admin look and feel, reporting exports, test database, migration tool.

---

## Step 2: Safety rails, impersonation, Demo State v1
**Builds:** isolated test database `nsubebtest`; migration tool fix; impersonation
(view and act modes, banner, audit, blocked actions); `nsubeb:demo-seed` and
`nsubeb:demo-passwords` commands.

**Seeded:** Demo State HQ, LGEAs Demo North and Demo South, the 5 demo schools,
all demo office and staff accounts, 3 demo learners with accounts.

**You log in and check:**
- [ ] As hq.admin: you can see both LGEAs and all 5 schools.
- [ ] As hq.admin: "View as" dn.admin works, a banner shows, and you see only Demo North's schools.
- [ ] Still impersonating: try to save anything. View mode refuses.
- [ ] Return to your account. Start "Act as" dps.teacher1. Try to change the password. It is refused.
- [ ] As hq.admin: impersonate a learner. You see only that learner's own pages.
- [ ] As dn.admin: you can impersonate dps.head (Demo North) but there is no option for South Community Primary.
- [ ] As dn.admin: try entering a Demo South school's URL by hand. Access is denied.
- [ ] As dps.head: there are no impersonation buttons anywhere.
- [ ] As hq.admin: the impersonation log shows every session above, with reasons.

---

## Step 3: KEMIS-style admin shell and reporting toolkit
**Builds:** the KEMIS backend look (sidebar, top bar, cards, tables, forms) for every
admin page; role-appropriate menus generated from permissions; state branding configurable
in the portal; one reporting toolkit where every report table offers screen view,
PDF, Excel and a chart from the same query, with filters, date, generated-by and branding;
the existing dashboards moved onto the toolkit. Public website untouched apart from fixes.

**Seeded:** nothing new beyond branding (Demo State logo and name).

**You log in and check:**
- [ ] Admin pages look and navigate like KEMIS, on desktop and phone.
- [ ] hq.admin, dn.admin, dps.head and dps.teacher1 each see a different, sensible menu.
- [ ] Any existing report: the PDF and Excel match the screen figures exactly.
- [ ] The PDF carries the state logo, filters, date and your name.
- [ ] Charts render and match the table.
- [ ] The public website still works.

---

## Step 4A: HQ academic standards, calendar control and Nasarawa reference data (done, Phase 4A)
**Builds:** HQ academic sessions and terms with a lifecycle (planned, open, closed), close and reopen with reasons and
audit, and one calendar guard used by every write path; education levels, class levels and school types; the
HQ-only subject catalogue, choice groups and versioned class-subject matrix (NERDC 2025); versioned grading systems,
standing bands, result formats, behaviour traits and comment bank, published by a second HQ officer; the Nasarawa
LGEAs, real school names (to be confirmed) and synthetic sample people.

**Seeded:** see brief section 45 and docs/SAMPLE_DATA_EXPECTED.md.

**You log in and check:** see the browser checks in docs/PHASE4A_REPORT.md.

---

## Step 4B: School academic setup (the big correction)
**Builds:** school class offerings per session (using the 4A class levels and class-subject matrix);
arm records under offerings; school subject selection from the approved list only;
class and subject teacher assignments; the school academic setup wizard with summary
and "copy from previous session"; safe migration of existing `class_groups` and
every module that uses them.

**Seeded:** 2025/2026 and 2026/2027 sessions with 3 terms; approved subjects per class
level; every demo school's offerings, arms and subject selections; teacher assignments
as listed in the brief, section 45.

**You log in and check:**
- [ ] As hq.officer2: create a new class level and add it to a new curriculum version (done in 4A); hq.admin publishes it.
- [ ] As cpk.head: the wizard shows ECCDE 1 to Primary 6 only (school type Primary with ECCDE). Add an arm to Primary 4, then archive it.
- [ ] As cpk.head: you cannot create a subject, only select from approved ones. You cannot remove a compulsory one.
- [ ] As cpk.head: the setup summary flags anything missing (for example, an arm with no class teacher).
- [ ] As cpk.teacher: you see only the classes and subjects assigned to you.
- [ ] As gjk.head: you see JSS levels only.

---

## Step 5: Learners: admission, ID login, accounts, progression
**Builds:** login by permanent learner ID and password; bulk admission from Excel
(template, validation, duplicates, preview, confirm, progress, recovery) with secure
account creation; printable one-time activation slips; placement into arms; individual and
bulk progression (promote, repeat, transfer, withdraw, complete, confirmed dropout, pending)
with full history.

**Seeded:** every demo learner with fixed populations (Primary 1 at Demonstration Primary
School: 160 = 85 male + 75 female across 4 arms), 2025/2026 history, repeaters, a transfer,
a dropout, a pending learner, and learners with a missing date of birth.

**You log in and check:**
- [ ] As dps.head: download the template, upload a 10-learner file with 2 deliberate errors, see the preview flag them, then confirm the rest.
- [ ] Print activation slips. A learner logs in with learner ID and sets a password.
- [ ] Move a learner from 1A to 1B. Both placements appear in their history.
- [ ] Bulk-promote Primary 1A into 2026/2027 Primary 2. Mark one repeater and one pending.
- [ ] A learner who does not return is NOT counted as a dropout automatically.

---

## Step 6: Statistics and educational intelligence
**Builds:** arm → class → school → LGEA → state statistics, all live from placements;
age and gender cross-tabs with configurable age bands and reference dates; progression,
repetition and dropout indicators with stated denominators; LGEA comparison report;
statewide class structure and enrolment report; historical and term, month, quarter and
half-year reports; planning indicators with configurable thresholds; drill-down everywhere;
small-number privacy; summary tables or caching for scale; every report on the toolkit
from step 3.

**Seeded:** LGEA Demo East; South Basic School moved to Demo East effective 2026/2027;
`docs/DEMO_STATE_EXPECTED.md` with all expected totals; a reconciliation test.

**You log in and check:**
- [ ] As dps.head: Primary 1 shows 4 arms, 85 male, 75 female, 160 total, with the arm-by-arm table.
- [ ] As dn.admin: JSS 1 across Demo North matches the expected file; click a total to drill down to the learners.
- [ ] As hq.emis: the statewide class report matches the expected file.
- [ ] As hq.emis: LGEA comparison for Primary 1 — figures, PDF, Excel and chart all agree.
- [ ] As hq.emis: a 2025/2026 report shows South Basic School under Demo South; 2026/2027 shows it under Demo East.
- [ ] Learners with no date of birth are reported as "missing", not guessed.

---

## Marks entry and central e-learning (done 20 December 2026, outside the numbered steps)
**Built:** marks by typing, Excel and AI photo; subject developers; topics by week and day; question
bank with LaTeX and pictures; practice and assessed tests with one transfer into a result column;
central lessons and video lessons; learner progress and streak; learning reports.
Prompt: PROMPT_MARKS_ELEARNING.md. Report: PHASE_MARKS_ELEARNING_REPORT.md. The CBT part of Step 8 and
the daily topic and diary part of Step 7 are covered here. Waiting for the owner's browser review.

---

## Step 7: Teaching integration and workflow corrections
**Builds:** HQ schemes of work (draft, review, approve, publish, version, import);
schools receive them automatically on subject selection; approved local adaptations;
lesson notes prefilled from the scheme; e-diary linked to the lesson note;
curriculum coverage statistics up to HQ; attendance registers per arm with aggregation;
separation of duties fixed for every publish step; `lesson_review_days` and `diary-entry`
either wired up or removed.

**Seeded:** published Primary 1 Mathematics First Term scheme; lesson notes and diary entries
by dps.teacher1; two weeks of attendance for Primary 1.

**You log in and check:**
- [ ] As hq.emis: draft a scheme. You cannot publish your own draft; a second HQ officer must.
- [ ] As dps.teacher1: the Week 1 topic prefills the lesson note. Submit it; dps.head reviews it.
- [ ] As dps.teacher1: record a diary entry. Coverage rises on the school and LGEA dashboards.
- [ ] Take attendance for 1A. The class, school and LGEA attendance figures update; missing registers are shown as missing, not as absences.

---

## Step 8: Assessment, results, report cards, CBT
**Builds:** HQ assessment policies (1 to 8 CAs plus exam, weights, grading, missing and
absent rules, versioned); one calculation service; score entry (single, class, Excel upload)
limited to assigned teachers; review, approval, publication and withdrawal with versions;
KEMIS-quality A4 report cards with dynamic CA columns, positions where allowed, attendance
from registers; printing for one learner, an arm, a whole class across arms, and the whole school;
marksheets, broadsheets and cumulative results; CBT practice mode (never official) and formal
CBT with score transfer to a CA component.

**Seeded:** scores under 2-, 3-, 4- and 8-CA policies; Primary 1A published, 1B not;
one practice and one formal CBT.

**You log in and check:**
- [ ] Open the sample PDFs for 2, 3, 4 and 8 CAs. Each fits one A4 page and looks at least as good as KEMIS.
- [ ] As a 1A learner: you see your published report. As a 1B learner: you see no report, even by typing the URL.
- [ ] Print all Primary 1 reports across 1A to 1D, and the whole-school bundle.
- [ ] Take a practice CBT. Your official scores do not change.
- [ ] Take the formal CBT. The score moves into the mapped CA once, never twice.

---

## Step 9: Acceptance, documentation and handover
**Builds:** walkthrough of the full 30-step workflow from the brief (section 35) using the Demo
State; screenshots or review materials for each area; academic architecture document with an
entity-relationship diagram; every register updated; final evidence report (brief section 43);
production readiness list.

**You check:**
- [ ] Walk the 30-step workflow yourself from hq.admin down to a learner.
- [ ] Read the final report. It claims nothing that was not run.
- [ ] Agree the list of what is needed before going live (hosting, backups, real data import, training).
