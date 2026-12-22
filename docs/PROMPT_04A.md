PHASE 4A — Headquarters academic standards, academic calendar control, Nasarawa reference data.
Work only inside C:\xampp\htdocs\NSUBEB\NSUBEB\portal. Parent KEMIS folder is read-only.
DEADLINE: Monday demonstration. Build what HQ uses; keep it clean and working.

STEP 0: Save this prompt unchanged as portal\docs\PROMPT_04A.md. Read the brief (sections
5, 6, 10, 13, 16, 28, 30, 44, 45), PHASE3A_REPORT.md, PHASE3B_REPORT.md (if present),
AGENTS.md, CLAUDE.md. Look at C:\xampp\htdocs\NSUBEB\kemis-reference\05-midterm-report.pdf and
06-termly-report-class.pdf: they show the owner's KEMIS mid-term and termly report formats.
They contain REAL children's data: copy only structure (sections, columns, keys, labels),
never any name, ID, score, school or comment from them into code, seeds, docs or tests.
All earlier rules apply (tests on nsubebtest only, backup before migrations, no destructive dev
commands, no passwords in files, no CDN, admin layout + shared components, reporting toolkit).
REUSE what exists (catalog, definitions/versioning, school_levels, calendar_closures, Results
scheme freezing, Ops policies). Do not build parallel structures. Justify any new table.

PART A — Academic calendar under HQ control
1. HQ (permission calendar.manage at HQ) creates academic sessions (name like 2025/2026, start,
   end) and terms within them (seed First, Second, Third Term; names/order dynamic). Per term:
   start, end, mid-term break start/end, mid-term report date, vacation date, next resumption
   date, holidays/closures (reuse calendar_closures). Working days ("times school opened") are
   computed from dates minus weekends and closures.
2. Status per session and per term: planned -> open -> closed. HQ marks exactly one session and
   one term as CURRENT. Closing a session closes all its terms.
3. Before closing, HQ sees a pre-close checklist (schools with unsubmitted/unapproved results,
   missing registers, pending admissions) and must confirm. Closing and reopening require a
   reason, are audited, and reopening needs a separate permission calendar.reopen. Both are
   blocked while impersonating (add to Impersonation::guard).
4. ENFORCEMENT, one central guard (e.g. App\AcademicCalendar::assertWritable($term|$session,
   $activity)) called by EVERY write path. Activities and their behaviour when closed are a
   configurable policy matrix seeded as:
     closed SESSION: no admission/enrolment/placement into it, no score entry, no attendance,
       no lesson notes/diary, no formal CBT; read-only.
     closed TERM: no score entry or upload, no CBT score transfer, no attendance marking or
       correction, no lesson notes/diary for that term, no formal CBT in that term.
     still allowed after term close (seeded, configurable): result approval, publication,
       report printing, viewing.
   Wire the guard into Education (enrolment/placement), Results (scores, uploads, revisions),
   Cbt (formal tests, attempts, transfer), Attendance (registers, corrections), Lessons
   (notes, diary). List every call site in the report.
5. Admin UI: "Academic sessions & terms" page with a timeline, status pills, Close/Reopen
   buttons, and the policy matrix (read-only for non-HQ).

PART B — School types, education levels, class levels
1. Education levels (dynamic; seed): Early Childhood Care Development and Education (ECCDE),
   Primary, Junior Secondary. HQ can add, edit, order, archive.
2. Class levels with stable IDs (dynamic; seed): ECCDE 1, ECCDE 2; Primary 1 to 6; JSS 1 to 3.
   Fields: education level, code, display name, display order, progression order (next class),
   optional age-for-grade range (leave empty unless HQ sets it), active/archived.
3. School types (dynamic, HQ-managed) each mapping to the education levels a school of that
   type may offer. Seed:
     Primary school with ECCDE -> ECCDE + Primary
     Primary school -> Primary
     Junior Secondary School -> Junior Secondary
     ECCDE centre -> ECCDE
     Basic school (Primary + JSS) -> Primary + Junior Secondary
   Each school (unit) has exactly one school type. Schools will later see ONLY class levels of
   their type's education levels (enforced server-side in Phase 4B; build the rule now as a
   service method + test).

PART C — Central subject catalogue and approved class subjects
1. Subjects are HQ-only (subjects.manage at HQ): code, name, short name, group, description,
   active/archived. Schools can never create subjects (test it).
2. Subject choice groups (dynamic): a group where a learner takes N of M options, e.g.
   "Nigerian Language" (choose 1: Hausa, Yoruba, Igbo), "Religious Studies" (choose 1 by
   learner religion: CRS, IRS/IS), "Trade subject" (choose 1 of 6).
3. Curriculum versions with an effective-from session. Approved class subjects: per curriculum
   version x class level: subject or choice group, status (compulsory / optional / choose-from-
   group), report order, and per class level min/max subject counts.
4. Seed curriculum version "Revised Basic Education Curriculum (NERDC 2025)", effective 2025/2026,
   for Primary 1 to JSS 3, with these approved lists:
   Primary 1-3 (min 9, max 10): English Studies; Mathematics; Nigerian Language (choose 1:
     Hausa, Yoruba, Igbo); Basic Science; Physical and Health Education; Religious Studies
     (choose 1: Christian Religious Studies, Islamic Studies); Nigerian History; Social and
     Citizenship Studies; Cultural and Creative Arts; Arabic Language (optional).
   Primary 4-6 (min 11, max 13): English Studies; Mathematics; Nigerian Language (choose 1);
     Basic Science and Technology; Physical and Health Education; Basic Digital Literacy;
     Religious Studies (choose 1); Nigerian History; Social and Citizenship Studies; Cultural
     and Creative Arts; Pre-vocational Studies; French (optional); Arabic Language (optional).
   JSS 1-3 (min 12, max 14): English Studies; Mathematics; Nigerian Language (choose 1);
     Intermediate Science; Physical and Health Education; Digital Technologies; Religious
     Studies (choose 1); Nigerian History; Social and Citizenship Studies; Cultural and Creative
     Arts; Trade subject (choose 1: Solar PV Installation and Maintenance, Fashion Design and
     Garment Making, Livestock Farming, Beauty and Cosmetology, Computer Hardware and GSM
     Repairs, Horticulture and Crop Production); French (optional); Arabic Language (optional).
   ECCDE 1-2: seed provisional learning areas (Pre-literacy, Pre-numeracy, Nigerian Language,
     Basic Science and Health Habits, Creative Arts, Social Norms, Physical Development) clearly
     marked "Provisional — to be confirmed by NSUBEB".
   Record in CONFIGURATION_REGISTER.md that the source is the NERDC approved subject list signed
   8 September 2025 (published by the Federal Ministry of Education), and that classes still on
   the previous curriculum in a given session can be given an earlier curriculum version by HQ.
5. UI: subject catalogue page; "Class subjects" page = matrix of class levels x subjects with
   compulsory/optional/choice indicators, bulk edit, and min/max counts.

PART D — Grading systems
1. HQ creates versioned grading systems: bands (grade letter, min, max, remark), assignable per
   education level (and optionally class level) and session. No gaps or overlaps (validate);
   decimals supported (e.g. 79.99).
2. Seed "NSUBEB Standard Grading": A 80-100 Excellent; B 70-79.99 Very Good; C 60-69.99 Good;
   D 50-59.99 Pass; E 40-49.99 Fair; F 0-39.99 Fail. Apply to Primary and JSS.
3. Also versioned "standing bands" for mid-term reports, seeded: Strong 70+, Good 60-69.99,
   Fair 50-59.99, Weak below 50.
4. ECCDE may use a different (descriptive) grading system; seed none, leave a clear empty state.

PART E — Result formats (assessment structure + report options)
1. HQ creates versioned result formats: ordered components (name, short label, max mark,
   type CA or Exam, counts-in-mid-term yes/no). Total must equal 100 (validate). Support 1 to 8
   CAs plus exam (brief section 28). Assign per session x education level (optionally class
   level); optionally allow schools to choose among approved formats (policy, default off).
   A format becomes frozen once any score uses it (reuse the existing frozen-scheme mechanism).
2. Report options per format (all toggles, as data): show class highest/lowest/average;
   comparison population (arm or whole class level); show position (default off); grade
   distribution; best subject and focus area; times present / times school opened (from
   attendance and calendar); vacation and resumption dates (from the term); affective domain;
   psychomotor domain; rating key; teacher comment; head teacher comment; signatures; stamp box;
   grading scale footer. Mid-term report options: CA-only percentage, "CAs completed x of y",
   performance-at-a-glance panel, standing.
3. Behaviour traits (dynamic): affective (seed Punctuality, Honesty, Attentiveness, Sense of
   Responsibility) and psychomotor (seed Handwriting, Handling Tools, Creativity, Submission of
   Assignments), rating key 1-5 (seed 5 Excellent, 4 Very Good, 3 Satisfactory, 2 Poor,
   1 Very Poor).
4. Comment bank: per average band, default teacher and head-teacher comments (seed short neutral
   comments you write yourself, e.g. "Outstanding performance." for 80+); teachers can override.
5. Seed format "Standard: 4 CAs + Exam": 1st CAT 10, 2nd CAT 10, Home Work 10, Project 10
   (all count in mid-term), Exam 60. Also seed "2 CAs + Exam" (20/20/60), "3 CAs + Exam"
   (10/10/20/60) and "8 CAs + Exam" (5 each = 40, Exam 60) for testing.
6. A preview panel on the format page showing the column headers and a worked example total.
   (The full report-card PDF renderer is Phase 8; do not build it now, but store everything it
   will need.)

PART F — Nasarawa reference data and sample data (replaces Demo State in brief section 45;
update section 45 in the brief accordingly and record the change)
1. Branding: state "Nasarawa State", board "Nasarawa State Universal Basic Education Board",
   short name "NSUBEB". Do NOT download or copy any official logo or crest; keep a neutral
   text placeholder and note "official logo to be supplied by NSUBEB".
2. LGEAs (real, permanent reference data, not sample): one LGEA office per Nasarawa LGA,
   linked to the existing lgas table (verify it holds these 13; fix if not): Akwanga (HQ
   Akwanga), Awe (Awe), Doma (Doma), Karu (New Karu), Keana (Keana), Keffi (Keffi), Kokona
   (Garaku), Lafia (Lafia), Nasarawa (Nasarawa), Nasarawa Eggon (Eggon), Obi (Obi), Toto (Toto),
   Wamba (Wamba). Names like "Lafia LGEA". Stable codes.
3. Schools (real names from public reports; mark each "To be confirmed by NSUBEB", store a
   source note, provisional codes):
     Akwanga LGEA: Akwanga Pilot Primary School (Primary school)
     Keffi LGEA: Kofar Hausa Primary School (Primary school); Yelwa Primary School (Primary
       school); Ibrahim Barde Nursery and Primary School (Primary school with ECCDE)
     Lafia LGEA: Lafia East Pilot Primary School (Primary school); LGEA Primary School Ombi
       Anzaku (Primary school); TA'AL Modern Nursery and Primary School (Primary school with ECCDE)
     Karu LGEA: Central Pilot Primary School, New Karu (Primary school with ECCDE); LEA Primary
       School Nyanya-Gwandara (Primary school); Government Junior Secondary School Koroduma
       (Junior Secondary School)
     Doma LGEA: LGEA Primary School Alwaza (Primary school); Government Junior Secondary School
       Owaza (Junior Secondary School)
     Nasarawa LGEA: LGEA Primary School Amaku (Primary school)
   Leave the other LGEAs with no schools (empty states must look right).
4. Sample people: synthetic staff and learners at these schools only, with culturally
   appropriate synthetic Nigerian names (never names of real people found online), tagged
   sample. UI shows a "SAMPLE DATA" badge on sample records and a dashboard notice whenever
   sample data is in scope. Add nsubeb:sample-purge (dev/test only; removes or retires only
   sample-tagged people) and list it as a mandatory go-live step in PRODUCTION_READINESS_REGISTER.md.
5. Accounts (sample, @demo.nsubeb.invalid): hq.admin, hq.emis, hq.officer2 (second HQ officer
   for separation of duties); lafia.admin, keffi.admin, karu.admin (LGEA admins); a head teacher
   for Central Pilot Primary School New Karu, Lafia East Pilot Primary School, Kofar Hausa
   Primary School and GJSS Koroduma; one teacher at each of those. Keep learner accounts for
   three learners at Central Pilot Primary School. nsubeb:demo-passwords covers them.
6. Sessions: 2025/2026 (closed, all three terms closed) and 2026/2027 (open; First Term current
   and open; Second and Third planned) with realistic term dates you choose, documented.
7. Retire old fixtures: set the DEMO-* and DEV-* units (and their users) inactive so they are
   hidden from directories, dashboards and statistics by default. Do not delete them. Report counts.
8. Update portal\docs\DEMO_STATE_EXPECTED.md (rename to SAMPLE_DATA_EXPECTED.md) with exact
   expected counts. nsubeb:demo-seed stays idempotent.

PART G — Navigation and permissions
Add HQ menu section "Academic standards" with: Sessions & terms, Education levels & classes,
School types, Subjects, Class subjects, Grading systems, Result formats, Behaviour & comments.
New permission codes (calendar.manage, calendar.reopen, subjects.manage, grading.manage,
formats.manage, or reuse existing ones if better; justify) granted to HQ roles by seed only.
Nothing in this part is visible to LGEA or school users except read-only views they need.
Separation of duties: publishing a new grading system or result format version needs a second
HQ officer (use the existing transition/approval mechanism).

PART H — Tests (business outcomes)
- Closing a term blocks score entry, CBT score transfer, attendance and lesson notes for that
  term in each module (one test per module), while result publication still works.
- Closing a session blocks enrolment/placement into it; reopen needs calendar.reopen + reason;
  both blocked while impersonating; audit rows exist.
- Only one current session/term at a time.
- School-type rule: a "Primary school" sees Primary class levels only; "Primary school with
  ECCDE" sees ECCDE + Primary; "Junior Secondary School" sees JSS only.
- A school user cannot create or edit subjects, grading systems or formats (403).
- Grading band validation rejects gaps/overlaps; format validation rejects totals other than 100;
  a format used by scores cannot be edited, only versioned.
- Seeded subject matrix matches the lists above exactly (counts per class level).
- Sample data: counts equal SAMPLE_DATA_EXPECTED.md; retired DEMO/DEV units do not appear in
  dashboards or directories.
- Full suite on nsubebtest: exact numbers; nothing previously passing may fail.

PART I — Leave it ready for me
Run nsubeb:demo-seed on nsubebdev; ensure database (3387) and server (8013) are running; do NOT
run nsubeb:demo-passwords. Update AGENTS.md, CLAUDE.md, HANDOVER_CURRENT.md,
DELIVERY_CHECKPOINT.md, CONFIGURATION_REGISTER.md, PRODUCTION_READINESS_REGISTER.md, and the
roadmap (Step 4 becomes 4A HQ standards and 4B school setup).

OUTPUT: portal\docs\PHASE4A_REPORT.md, max 1,100 words:
1 Calendar: statuses, guard, every call site, policy matrix 2 School types and class levels
3 Subjects, choice groups, curriculum version, seeded matrix counts 4 Grading and standing bands
5 Result formats, report options, behaviour traits, comment bank 6 Nasarawa data: LGEAs,
schools, sample people counts, retired fixtures 7 Permissions and menu 8 Tests (names,
pass/fail) and full-suite result (exact) 9 Deviations 10 Browser checks for hq.admin,
hq.officer2, lafia.admin and the Central Pilot Primary School head teacher: exact pages and
what each should show, including closing a term and seeing score entry refused.
Print the full report in your reply. Do not claim anything you did not run.
