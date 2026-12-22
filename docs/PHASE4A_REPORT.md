# Phase 4A report: HQ academic standards, calendar control, Nasarawa data

18 December 2026. Tests ran on nsubebtest; the seed ran on nsubebdev after a verified backup (`restore5b6527eeded0.sql`, 93 checksums).

## 1 Calendar
- Sessions and terms are catalog rows with a new `status`: planned → open → closed. `eligible` marks the current one; `makeCurrent` keeps exactly one session and one term. Closing a session closes its terms.
- Close needs calendar.manage, a reason and the checklist confirmation. Reopen needs calendar.reopen and a reason. Both are audited (`calendar.closed`, `calendar.reopened`) and refused while impersonating.
- The pre-close checklist lists unapproved sheets, schools without registers and pending transfers.
- Terms record mid-term, vacation and resumption dates; working days are weekdays less closures.
- Guard: `AcademicCalendar::assertWritable` / `assertDayWritable`. The matrix is a versioned `calendar_policy` definition, editable on /standards/calendar.
- Call sites (25):
  - Education.php 309 (register), 327 (place).
  - EducationAdmin.php 272 (status), 397 (transfer request), 536 (transfer completion).
  - Results.php 317 (writeScores: scores and upload), 404 (behaviour), 434 (submit), 453 (approve), 465 (return), 478 (release), 492 (revise), 560 (card).
  - Cbt.php 70 (formal create), 87 (publish), 97 (transfer), 155 (formal attempt).
  - Attendance.php 135 (mark), 210 (correct), 233 (approve correction).
  - Lessons.php 103, 115 (note), 131 (submit), 162 (file), 192 (diary).

## 2 School types and class levels
- Education levels: ECCDE, Primary, Junior Secondary.
- Class levels: 11 (ECCDE 1–2, Primary 1–6, JSS 1–3), each with order, progression chain and age range.
- School types (`classification_levels`, a new table):

| School type | Levels |
|---|---|
| Primary school with ECCDE | ECCDE + Primary |
| Primary school | Primary |
| Junior Secondary School | JSS |
| ECCDE centre | ECCDE |
| Basic school | Primary + JSS |

- `Standards::classLevels` enforces the type when a class is created.

## 3 Subjects and curriculum
- 31 HQ-only subjects.
- Choice groups: Nigerian Language (1 of 3), Religious Studies (1 of 2), Trade (1 of 6).
- Curriculum `nerdc-2025`, effective 2025/2026. Items, min and max per level:

| Levels | Items | Min | Max |
|---|---|---|---|
| ECCDE 1–2 (provisional) | 7 | 7 | 7 |
| P1–3 | 10 | 9 | 10 |
| P4–6 | 13 | 11 | 13 |
| JSS1–3 | 13 | 12 | 14 |

- The NERDC source and the override route are in CONFIGURATION_REGISTER.md.

## 4 Grading
- "NSUBEB Standard Grading" (A–F) for Primary and JSS.
- Standing bands: Strong 70+, Good, Fair, Weak <50.
- Bands go to two decimals; gaps and overlaps are rejected.
- ECCDE has none, and the page shows a warning empty state.

## 5 Result formats
- Formats: std-4ca (10/10/10/10/60), ca2, ca3, ca8.
- 2025/2026 and 2026/2027 × Primary and JSS are assigned to std-4ca. `Results::schemeFor` uses the assignment.
- 19 report-option toggles are stored per version; Phase 8 renders them.
- Preview with a worked total.
- A used version is frozen (edit refused; new version allowed).
- 8 behaviour traits, rating key 5–1, and a 6-band comment bank that I wrote.

## 6 Nasarawa data
- 13 LGEAs `LGEA-<LGA>` with HQ towns.
- 13 schools with provisional codes, each "To be confirmed by NSUBEB".
- 200 sample people: 165 learners (161 open) and 35 staff. Primary 4A at Central Pilot has 12 placed learners and teachers assigned.
- 17 accounts.
- Sessions 2025/2026 closed; 2026/2027 open with First Term current (14 Sep–18 Dec 2026).
- SAMPLE DATA badge and dashboard notice. `nsubeb:sample-purge` added.
- Retired on dev: 19 units (9 DEMO, 7 DEV, 3 QA below DEV) and 24 users. Second run: 0 retired, 0 new audit rows.

## 7 Permissions and menu
- New permissions: calendar.manage, calendar.reopen, subjects.manage, grading.manage, formats.manage. Admin roles get them through the base seed only.
- references.manage is reused for levels and types, since it already governs Configuration Centre references.
- Roles: "Academic Standards Officer" (hq.officer2, no reopen); emis-officer gains the four manage rights.
- New HQ menu section "Academic standards" with 8 items.
- Policies: `standards_second_officer` (default 1) and `school_format_choice` (default 0).

## 8 Tests
Phase4ATest, 12 tests, all pass: score entry, CBT transfer, attendance and lesson notes each blocked by a closed term (release still works); session close blocks enrolment and placement, plus reopen and impersonation rules; one current session and term; school-type rule; 403 for school and LGEA users; validation, second officer and frozen formats; seeded standards; sample counts; sample purge.

DemoStateTest, ShellTest and Phase3BTest were rewritten for the Nasarawa data.

**Full suite: 92 tests, 2487 assertions, OK (5 min 56 s), storage/p4a-final.txt.**

## 9 Deviations
- **Second-officer rule.** It broke four older tests that published HQ schemes as the drafter. They now publish as a second officer. The rule stands.
- **Refusal audit.** Refusals are shown (error key `calendar`) but not audited, because the request transaction rolls the audit back.
- **Reference PDFs.** The KEMIS PDFs (docs/reference/kemis) were read for section structure only, with data masked. Nothing was copied.
- **Not in this phase:** the school format-choice UI (4B) and the Phase 8 PDF renderer.
- **To confirm:** ECCDE min/max 7/7 (my assumption); pass mark 40 (derived from the bands).
- First Term ends today, 18 December.
- Phase3BTest no longer checks male/female tiles.
- hq.admin keeps a harmless assignment at the inactive DEMO-HQ unit.
- **Browser checks.** I did not run them: there are no passwords, and I did not run demo-passwords. Pages were checked by HTTP tests.

## 10 Browser checks (after `php artisan nsubeb:demo-passwords`)
**hq.officer2**
- Sidebar has "Academic standards".
- /standards/grading: save a new version; Publish is disabled for your own draft.
- /standards/formats: a total of 90 is refused. Preview std-4ca: 10/10/10/10/60, worked total 75.
- /standards/class-subjects: matrix of 11 columns; ECCDE shows "Provisional".
- /standards/calendar: no Reopen on 2025/2026 ("needs calendar.reopen").

**hq.admin**
- Publish hq.officer2's draft on /standards/grading.
- /standards/calendar: 2025/2026 Closed, 2026/2027 Open and current, First Term current.
- /schools: 13 Nasarawa schools, no Demo or DEV units.
- /lgeas: 13 LGEAs; Awe and others empty.
- Dashboard: SAMPLE DATA notice.

**lafia.admin**
- /schools shows the 3 Lafia schools only.
- /standards/grading returns 403, and there is no Academic standards menu.

**Central Pilot head (cpk.head), then hq.admin**
- cpk.head: /results, Primary 4A, First Term 2026/2027. Enter English 1st CAT for a learner and save: accepted, scheme std-4ca.
- hq.admin: /standards/calendar, First Term → Pre-close checklist, then Close with a reason and the confirmation.
- cpk.head: save another score; it is refused with "First Term is closed…".
- hq.admin: Reopen First Term with a reason.
- /learners shows the "Sample data" badges.
