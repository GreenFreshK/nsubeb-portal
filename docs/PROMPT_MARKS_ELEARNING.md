PHASE — Marks entry (3 methods) and Central E-learning (CBT, lesson notes, video lessons).
Work only inside C:\xampp\htdocs\NSUBEB\NSUBEB\portal. The parent folder C:\xampp\htdocs\NSUBEB\NSUBEB
(original KEMIS) is a READ-ONLY reference.

STEP 0 — Save and read
Save this prompt unchanged as portal\docs\PROMPT_MARKS_ELEARNING.md. Read
portal\docs\NSUBEB_ARCHITECTURE_BRIEF.md (sections 13, 14, 15, 28, 29, 31, 40, 44), every
report in portal\docs\, AGENTS.md, CLAUDE.md, HANDOVER_CURRENT.md and DELIVERY_CHECKPOINT.md.

STEP 1 — Establish the current state (do this before designing anything)
Much has been built since the last documented phase. Inspect the ACTUAL code and dev database:
- Academic structure: sessions, terms, statuses and the calendar guard; class levels; school
  class offerings and arms; general (central) subjects, approved class subjects, choice groups,
  school subject selections; learner placements and learner subject/option assignments;
  teacher teaching assignments (arm x subject); grading systems; result formats/assessment
  components and their versioning.
- Existing modules: app/Results.php (result_sheets, scores, result_revisions, frozen schemes),
  app/Cbt.php (cbt_tests, cbt_attempts, questions), app/ELearning.php, app/Curriculum.php
  (schemes, scheme_weeks), app/Lessons.php (lesson_notes, diary_entries), the reporting toolkit,
  impersonation guard, Ops policies, media/private file storage.
- In KEMIS (read-only), inspect marks entry IN DETAIL: app/Http/Controllers/**/Marks/*
  (StudentMarksController, Unified*, SixteenCA*, Comment*, MockExam*, AiMarksScanController),
  their routes, Blade views and JavaScript: the class-wide grid, how CA columns are drawn,
  keyboard/paste behaviour, Excel import/export, and the AI scan flow. Also inspect KEMIS E_Exams.
  Record what to reproduce (the user experience) and what NOT to copy (no range validation, no
  teacher/subject/school checks, float arithmetic, answer key sent to the browser, client-side
  timer, no eligibility check, resubmission, school_id taken from the request).
Write portal\docs\CURRENT_STATE_MARKS_ELEARNING.md: what exists, what works, gaps, and the
exact tables/services you will extend. EXTEND existing structures; justify every new table.

Standing rules: tests run only on nsubebtest; back up nsubebdev before migrations; no
destructive dev commands; no passwords or API keys in any file except .env (add names only to
.env.example); no CDN (vendor every asset locally); every admin page uses the admin layout and
shared components; every statistical table uses the reporting toolkit (screen, PDF, Excel,
chart); impersonation guard covers approve/publish/release actions; the AcademicCalendar guard
covers every write into a session/term; all scoping through Registry::units.

Build in this order. Finish, test and seed each part completely before starting the next.

============================================================
PART A — MARKS ENTRY (three methods, one score store)
============================================================
All three methods write to the SAME score records through ONE service (e.g. App\Marks), which
enforces: the user teaches that arm x subject (or holds the school's marks-officer permission);
the learner is currently placed in that arm and actually offers that subject (including choice-
group options); the term is open (calendar guard); each value is within 0..component max with
the decimal precision set by policy; and missing, zero, absent and exempt are distinct states.
Every score records its source (manual, excel, ai-scan, cbt) and who entered it. Calculation of
totals, grades and positions uses the single result calculation service only.

A1. Direct entry on the system (reproduce and improve the KEMIS experience)
- Pick session > term > class arm > subject (only the user's assignments are offered).
- Class-wide grid: learners as rows (photo, name, learner ID), one column per component of the
  applicable result format, with the max shown in the header (e.g. 1st CAT /10), then live
  Total, Grade and Remark.
- Keyboard: Enter/Tab/arrows move between cells; paste a block from Excel or Google Sheets;
  values outside the range turn red and cannot be saved; A = absent, X = exempt.
- Autosave as draft, with "saved" indicators and offline-safe retry. Progress chips:
  complete / incomplete / invalid.
- Single-learner entry (all subjects for one learner) for officers who hold the permission.
- Subject teachers' comments, plus the class teacher's comments, behaviour ratings and
  attendance summary screens, where the format requires them.
- Submit for review > approve > release, using the existing Results workflow. After
  submission, a change requires a reason and creates a revision record. Approve and release
  are blocked while impersonating.

A2. Excel marks entry
- Download a PRE-FILLED template for an arm x subject x term. It contains:
  - an Instructions sheet;
  - a Scores sheet with learner ID and name locked, and one column per component with
    0..max data validation and the max in the header;
  - a hidden identity block (school, arm, subject, term, format version and a checksum).
  A file for a different arm, subject, term or format version is rejected with a clear message.
- Also offer a whole-arm template with one sheet per subject.
- Upload > PREVIEW showing new, changed, unchanged and invalid cells per learner > confirm.
  Nothing is saved before confirmation.
- Unknown learner IDs, extra rows and edited locked cells are reported, never imported.

A3. AI scan of a mark sheet
- Add "Print scan-ready mark sheet". It is a PDF for an arm x subject x term, with learner ID,
  name and a short row code on every line, and boxes per component. Teachers fill it by hand.
- Upload a photo or PDF of the sheet (or of the school's own handwritten sheet). A provider-
  agnostic AiExtractor reads it, matches rows to learners (row code or ID first, then name
  similarity) and returns values with a confidence level per cell.
- Preview screen: the image beside the grid. Low-confidence and unmatched cells are
  highlighted, and the teacher must confirm or correct them before saving as draft.
- Source = ai-scan. The uploaded image is kept privately as evidence and linked to the batch.
- AI is DISABLED unless its key is in .env (name the variables in the report). Send only the
  uploaded sheet. The images contain learner names, which is personal data under the Nigeria
  Data Protection Act 2023, so the feature also needs an explicit policy switch "AI marks scan
  approved by NSUBEB" (default off). Add the processor approval to
  PRODUCTION_READINESS_REGISTER.md. Log usage (who, when, file size), never the key.

A4. Oversight
- On the reporting toolkit: marks-entry completion by school, arm, subject and teacher for a
  term (complete / partial / not started); school, LGEA and HQ views with drill-down.

============================================================
PART B — CENTRAL E-LEARNING GOVERNANCE (needed by C, D and E)
============================================================
B1. Central content belongs to SUBEB (HQ). An HQ page assigns SUBJECT DEVELOPERS: any staff
    member, from any school or office, as developer for subject x class level(s), with start
    and end dates. Developers can author central content only for their assignments (server-side).
B2. Permission content.review/publish for SUBEB quality-assurance officers.
B3. Workflow for every central item (question, practice test, lesson, video): draft >
    submitted > published, or returned with comments > archived.
    - Items are versioned, and every transition is audited.
    - The publisher must be a different officer from the author.
    - Publishing is blocked while impersonating.
B4. SCHEME BY WEEK AND DAY: SUBEB's scheme of work gives each term week ordered daily items
    (day 1..n: topic, subtopic, objectives). Every central item links to curriculum version +
    class level + subject + term + week (+ day/topic), so content is reused across sessions.
B5. School teachers cannot author central content without a developer assignment (test it).

============================================================
PART C — E-EXAMS / COMPUTER-BASED TESTING (two kinds)
============================================================
C1. Question bank
- Question types:
  - single-answer MCQ;
  - multiple-answer MCQ;
  - true/false;
  - short answer (accepted answers, case- and space-insensitive);
  - numeric (value + tolerance).
- Fields: stem, options, correct answer(s), explanation/worked solution, marks, difficulty,
  and tags (subject, class level, term, week, topic).
- LaTeX in stems, options and explanations: inline \( \) or $...$, display \[ \] or $$...$$.
  Rendered with locally vendored KaTeX, with a live preview in the editor. Invalid LaTeX shows
  as a preview error and never breaks a page.
- Images on stems and options:
  - PNG, JPEG or WebP, with size limits, re-encoded on upload;
  - alt text required;
  - stored privately and served only to authorised users.
- All rich text is sanitised server-side. Duplicate questions within a subject are detected.
- Two scopes:
  - CENTRAL bank: subject developers, for practice and for SUBEB central tests;
  - SCHOOL bank: a teacher's own questions for assessed tests in their assigned arms/subjects,
    visible only within that school. Teachers may also reuse published central questions.

C2. Bulk question import, always into DRAFT with a preview of every parsed question
    (rendered LaTeX and images, per-question errors) before saving:
- Typed .txt in a documented format. Write portal\docs\CBT_IMPORT_FORMAT.md with examples:
  numbered questions, options A) to E), ANSWER:, and optional EXPLANATION:, TYPE:, MARKS:,
  DIFFICULTY:, TOPIC:, WEEK:.
- Word .docx in the same layout (phpoffice/phpword). Embedded images are extracted and
  attached to the right question or option. Macros are rejected, and size limits apply.
- An on-screen editor, plus a "paste many" box that uses the .txt format.
- OPTIONAL AI: the same AiExtractor turns messy text, a .docx or a photo/scan of a question
  paper into the draft preview. Off unless its key is in .env. Output always needs human
  correction before saving.
- Downloadable sample .txt and .docx files.

C3. KIND 1 — PRACTICE CBT (self-initiated; never official)
- A practice test belongs to session x class level x subject x term (optionally narrowed to
  week/topic). It is built from the central bank and published by SUBEB.
- Settings: a random draw from a pool or a fixed list; shuffle questions and options; optional
  time limit; attempts (default unlimited); pass mark; answers shown after submit.
- A test can be cloned into a new session in one click.
- Practice NEVER writes to scores. Availability after term close follows the calendar policy
  matrix (activity cbt.practice, seeded as allowed).

C4. KIND 2 — ASSESSED CBT (recorded as real scores and graded at term end)
- Created by either:
  (a) a school teacher, for their own arm(s) x subject, from the school or central bank; or
  (b) SUBEB, as a CENTRAL test for class level x subject x term. A central test is published to
      every school offering that class and subject (or to selected LGEAs/schools), with a
      statewide window.
- Delivery mode: "Timed exam" (scheduled window + duration) or "Assignment" (open for N days,
  timed or untimed). Settings: attempts (default 1; if more are allowed, the scoring rule is
  best, last or average), question and option shuffling, extra-time accommodation per learner.
- Mapping: each assessed test is mapped to ONE component of the applicable result format and
  term (e.g. 2nd CAT /10, Assignment /10, Exam /60). The raw score is scaled to that
  component's maximum using a documented rounding policy.
- Transfer into the score sheet:
  - performed by the teacher or the school's marks officer, after review;
  - source = cbt;
  - happens exactly once (a duplicate transfer is impossible);
  - if a score already exists, the officer must choose to keep or replace it, with a reason;
  - blocked once the sheet is approved, or once the term is closed.
- Central SUBEB tests transfer per school by the school's officer. SUBEB sees statewide
  completion.
- Learners see their assessed score immediately or only after release, per a policy set per test.
- Integrity: correct answers never reach the browser; eligibility is checked on every request;
  the window is enforced server-side; leaving full screen or switching tabs is logged and shown
  to the teacher; every start and submission is audited.
- The existing formal CBT becomes the "Timed exam" mode of assessed CBT. Do not keep two engines.

C5. One attempt engine for both kinds
- The question/option order is frozen per attempt, and correct answers are never in any page
  or JSON before submission.
- Answers autosave per question. A navigation grid shows answered / flagged / unanswered.
  Attempts resume after a refresh or disconnect.
- The timer is server-authoritative, with auto-submit at the deadline.
- Phone-friendly and works on low bandwidth. Keyboard: A to E, next/previous.
- Marking is server-side. The result shows score, percentage, grade (from the HQ grading
  system), time taken and a per-topic breakdown. The practice review shows the learner's
  answer, the correct answer and the explanation.
- Rate limiting, and one active attempt per test per learner.

C6. Learner eligibility (server-side, for both kinds)
- A learner sees only tests for:
  - their CURRENT placement's class level (and arm, for school-level assessed tests);
  - subjects they actually offer, including their choice-group option (e.g. only Hausa if
    Hausa is their Nigerian language; CRS or IS as assigned);
  - published or opened tests;
  - their current session.
- Past terms of the current session remain open for practice revision.

C7. Progress and daily streak
- "My progress":
  - attempts over time (chart);
  - average and best per subject;
  - topic mastery (strong / developing / weak);
  - recommended next practice (weakest topics);
  - assessed scores, once visible.
- DAILY LEARNING STREAK:
  - A day counts when the learner completes at least one learning activity: a finished practice
    or assessed attempt, a lesson completed (Part D), or a video watched (Part E).
  - Days are in Africa/Lagos.
  - Show current streak, longest streak, a 12-week activity heatmap and milestone badges (3, 7,
    14, 30 days).
  - Computed from activity records only.

C8. Staff analytics on the reporting toolkit
- Teacher: participation and averages for their arms/subjects, weakest topics, test completion.
- School, LGEA and HQ: practice participation, assessed-test completion, and averages by
  subject and class level, with drill-down.
- Developers: question statistics (percentage correct, discrimination) and import history.

============================================================
PART D — CENTRAL LESSON NOTES
============================================================
D1. Subject developers author lessons against the daily scheme item:
- title and objectives;
- rich content in a vendored, open-licence editor, sanitised;
- KaTeX maths, images, tables and PDF attachments;
- "Check your understanding", linked to the matching practice questions;
- reading time.
Lessons use the Part B workflow and versioning.
D2. Learners:
- Term > Week > Day view for their class and offered subjects;
- "Mark as completed" (counts towards the streak);
- bookmarks and progress per subject;
- "Print / Save as PDF" through a print stylesheet.
D3. School teachers assigned to the arm x subject:
- read the central lesson;
- add a LOCAL SUPPLEMENT (notes and files, with author and reason) stored separately, which
  never alters the central lesson;
- "Mark as taught" per arm with a date. This creates or links an e-diary entry (reuse
  diary_entries: scheme item, delivery status, unfinished content and reason).
- upload EVIDENCE such as a PDF lesson plan (validated, stored privately);
- optionally start a lesson note prefilled from the central lesson (reuse lesson_notes).
D4. Curriculum coverage: scheme items taught against planned to date, from the calendar week,
    per arm, school, LGEA and state, on the reporting toolkit with drill-down.

============================================================
PART E — VIDEO LESSONS (Bunny Stream)
============================================================
E1. Read the current Bunny Stream documentation (docs.bunny.net) and implement against it:
- create the video object through the API;
- browser-side TUS direct upload with a short-lived server-generated signature, so the API key
  never reaches the browser;
- an encoding-status webhook, with verification;
- thumbnails;
- playback through the Bunny embed player with TOKEN-AUTHENTICATED, expiring URLs.
Cite the documentation pages you used.
E2. Configuration lives in .env only (library ID, API key, CDN hostname, token-auth key, and a
    webhook secret if applicable), with the names in .env.example. If it is not configured,
    show "Video storage not configured" and nothing else breaks.
E3. Subject developers author videos linked to the daily scheme item: title, description,
    duration, captions (VTT) and transcript. Videos use the Part B workflow.
E4. Learners: Term > Week > Day view. Watch progress comes from player events (verify the
    player event API in the docs). A video counts as watched at a configurable threshold
    (seed 80%), which counts towards the streak.
E5. Views and completion by subject, class, school and LGEA, on the toolkit.

============================================================
LEARNER HUB — "My Learning"
============================================================
In the learner menu:
- TODAY: for each offered subject, today's scheme item, computed from term dates, weeks and
  closures, with its lesson, video and practice links;
- Practice CBT;
- Assessed tests (open now, upcoming, completed);
- Lessons and Videos;
- My progress (with the streak).
Clean and encouraging, light and dark modes, excellent on a phone.

============================================================
SEED DATA (synthetic and idempotent through nsubeb:demo-seed; questions and lessons are
original — never copied from WAEC, NECO, BECE or any published paper)
============================================================
- Reuse the learners, teachers, schools, classes, arms and subject selections already on the
  system. Where gaps exist, add sample records only, tagged sample.
- Accounts:
  - developers dev.maths and dev.english (Primary 4 and JSS 1 Mathematics and English Studies);
  - reviewer hq.officer2;
  - one teacher with a Primary 4 arm assignment and one with a JSS 1 arm assignment.
- First Term of the current session, weeks 1 to 4: daily scheme items for those four subject x
  class combinations.
- Questions: at least 40 published central questions per combination, covering every type, with
  at least 10 using LaTeX and at least 5 with images (diagrams you generate yourself).
- Two practice tests per combination.
- Assessed tests:
  - one teacher assignment test (Primary 4 Mathematics, mapped to the Assignment or a CA
    component);
  - one SUBEB central test (JSS 1 English Studies, mapped to a CA component), with submitted
    attempts for some learners and one transfer completed.
- Marks entry:
  - a Primary 4 arm with direct-entry scores partly filled;
  - one Excel batch imported;
  - one AI-scan batch in preview state (only if AI is configured; otherwise a sample scan-ready
    sheet PDF).
- Lessons: weeks 1 and 2 published, one teacher supplement, one "taught" record with PDF
  evidence.
- Videos: week 1 records in "awaiting upload" (no fake video URLs).
- One learner with 6 consecutive past days of activity, so the streak and charts show data.
- Update portal\docs\SAMPLE_DATA_EXPECTED.md with exact counts.

============================================================
TESTS (business outcomes, not HTTP 200 only)
============================================================
- Marks:
  - a teacher can enter only for their arm x subject;
  - out-of-range, zero, absent and missing are handled distinctly;
  - closed term blocks all three methods;
  - Excel: rejects a template for another arm, subject or format version, previews changes and
    saves only on confirm;
  - AI scan: refused when disabled or not approved; low-confidence cells require confirmation;
  - revisions after submission need a reason;
  - totals and grades come from the single calculation service.
- Governance:
  - a developer authors only within their assignment;
  - a teacher without an assignment cannot author central content;
  - an author cannot publish their own item;
  - publishing is blocked while impersonating.
- Import:
  - .txt and .docx give the correct counts and answers, keep LaTeX intact, and attach docx
    images to the right question;
  - malformed items are reported in the preview and not saved.
- Eligibility:
  - the wrong class, an unoffered subject and the wrong choice option are never visible,
    including by direct URL;
  - unpublished or unopened tests are invisible.
- Security: correct answers are absent from every response before submission (assert on the
  HTML and JSON).
- Engine:
  - server deadline auto-close;
  - resume works;
  - one active attempt;
  - marking is correct for every type, including numeric tolerance and multi-answer.
- Practice never writes scores.
- Assessed:
  - scaling to the component max is correct;
  - transfer happens exactly once;
  - an existing-score conflict needs a choice and a reason;
  - transfer is blocked after sheet approval or term close;
  - a central test reaches only eligible schools.
- Streak: consecutive days count, a gap resets it, Africa/Lagos boundaries apply, and lesson and
  video activity count.
- Lessons: a supplement never changes the central lesson; "taught" creates the diary link and
  stores the evidence; coverage reconciles across arm, school, LGEA and state.
- Video: the signed URL expires; the API key never appears in any response; the unconfigured
  state works.
- Analytics: an LGEA user sees only their own schools; exports match the screen (fingerprints).
- Full suite on nsubebtest: exact numbers; nothing previously passing may fail.

============================================================
LEAVE IT READY
============================================================
- Run nsubeb:demo-seed on nsubebdev.
- Make sure the database (3387) and the server (8013) are running.
- Do NOT run nsubeb:demo-passwords.
- Update AGENTS.md, CLAUDE.md, HANDOVER_CURRENT.md, DELIVERY_CHECKPOINT.md,
  CONFIGURATION_REGISTER.md, PRODUCTION_READINESS_REGISTER.md, the roadmap and .env.example.

OUTPUT: portal\docs\PHASE_MARKS_ELEARNING_REPORT.md, max 1,500 words:
1 Current state found and the gaps closed
2 Marks entry: direct, Excel and AI scan (what was reproduced from KEMIS, what was fixed)
3 Governance and the scheme by week/day
4 Question bank, LaTeX, images and import formats
5 Practice CBT
6 Assessed CBT: teacher and central tests, mapping, scaling, transfer
7 Attempt engine and eligibility
8 Progress and streak
9 Lessons, supplements, "taught" + evidence, coverage
10 Video: Bunny integration, documentation pages cited, .env variable names
11 Seeded data (counts, accounts)
12 Tests (names, pass/fail) and full-suite result (exact)
13 Deviations
14 Browser checks, with exact steps for:
   - the Primary 4 teacher: direct entry, Excel round trip, scan-ready sheet;
   - a Primary 4 learner: practice test, score, review, progress, streak, the assignment test;
   - a JSS 1 learner: LaTeX questions, the central test;
   - dev.maths: import the sample .txt and submit;
   - hq.officer2: publish;
   - the school marks officer: transfer CBT scores.
Print the full report in your reply. Do not claim anything you did not run.
