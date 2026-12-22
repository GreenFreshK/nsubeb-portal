# Current state before the Marks and E-learning phase

Read from the code and from `nsubebdev` on 20 December 2026, before any change of this phase.

## 1. Academic structure

| Area | What exists | State on nsubebdev | Gap for this phase |
|---|---|---|---|
| Sessions, terms | `catalog` (session, term), `App\AcademicCalendar` (`assertWritable`, lock matrix) | 2025/2026 is current, Third Term open, First and Second Term closed. 2026/2027 is planned. The owner chose this to try promotion | No activity for practice CBT or central content |
| Class levels | `catalog` type level, 11 levels | Complete | None |
| Classes and arms | `school_arms`, `class_groups`, `placements` | 733 classes, 7,352 learners placed | None |
| Subjects of a class | `level_subjects` per school and level (`App\ClassSubjects`) | 18 rows: Primary 4 at Central Pilot (11), and a few at other schools | No JSS 1 class with subjects |
| Choice groups | `catalog` type subject_choice: Nigerian Language, Religious Studies, Trade | 3 groups | **No record of which option a learner takes** |
| Teachers | `teaching` (class, subject, person) | 13 rows | No JSS 1 teacher |
| Grading, result formats | `App\Grading`, `App\ResultFormat`, versioned `definitions`; each sheet keeps its version | ECCDE comments; Primary 20, 20, 60; JSS 10, 10, 20, 60 | No subject teacher's comment |
| Curriculum | Definition `nerdc-2025` (class level by subject) | Published | None |

## 2. Modules

| Module | Works now | Gaps |
|---|---|---|
| `App\Results` (`result_sheets`, `scores`, `result_revisions`) | One calculator in tenths, frozen schemes, submit, return, approve, release, reasoned corrections, report cards | Plain form for entry. Any placed learner is listed, even without the subject. Upload saves at once with no preview. No exempt state. No record of the batch. No completion report |
| `App\Cbt` (`questions`, `cbt_tests`, `cbt_attempts`) | Single-answer questions, marking on the server, no key in the page | One class per test, no practice, one page with no autosave, no images or LaTeX, no workflow. A transfer can be repeated and overwrites without asking |
| `App\ELearning` (`courses`) | School courses with approval and class assignment | Not tied to a scheme, week or day |
| `App\Curriculum` (`schemes`, `scheme_weeks`) | Weekly scheme for one term of one session | No days, and nothing carries over to the next session |
| `App\Lessons` (`lesson_notes`, `diary_entries`) | Notes with review, diary, coverage by week | No daily topic and no evidence files |
| `App\Reports` | One `ReportResult` for screen, PDF, Excel and CSV, with a fingerprint | Charts only on the enrolment pages |
| `App\Ai` | Photo reading for admissions and staff, service chosen by headquarters | Nothing for marks or questions |
| Impersonation guard, `Ops::POLICIES`, private files, audit | In use everywhere | Needs entries for the new actions |

All of these tables except the structure tables are empty on nsubebdev: no sheets, scores, questions, tests, schemes, notes, diary entries or courses. No data has to be converted.

## 3. KEMIS reference (read only)

**Files read:** `StudentMarksController`, `AiMarksScanController`, `StudentMarksImport`, `E_ExamController`, `QuestionController`, `QuizController`, `marks/unified_entry.blade.php`, `exam/cbt_exam.blade.php`. The other marks controllers and the routes were listed and searched, not read line by line.

**Reproduce (the experience only):**
- choose class, subject and term once, then one grid for the whole class;
- one column for each CA with its maximum in the heading, then the exam;
- Enter and the arrow keys move between cells;
- template download and upload from the same page;
- a blank sheet to print;
- scan, preview, correct, then save; rows matched by ID first and name second;
- the exam screen with one question at a time, a question map and a timer.

**Do not copy:**

| Found in KEMIS | Effect |
|---|---|
| No range check on typed marks. Upload and scan cut a high mark down to the maximum | A wrong mark is stored silently |
| A word in a mark cell becomes 0 | Absent and zero are mixed up |
| No check that the user teaches the subject | Any teacher can change any class |
| `(float)` totals | Rounding differences |
| Answers sent to the browser with the question | The key is readable |
| Timer in the browser only, no check of the learner's class, a test can be sent again | Scores cannot be trusted |
| Raw AI answers with learner names written to the log | Privacy |

## 4. What will be extended

| Existing | Extension |
|---|---|
| `scores` | `exempt`, `batch_id`; sources manual, excel, ai-scan, cbt |
| `Results::writeScores` | Replaced by `App\Marks`, the one way to write a score |
| `App\ResultFormat::SHOW` | Choice "Subject teacher's comment" |
| `questions`, `cbt_tests`, `cbt_attempts` | Types, scopes, workflow, versions, kinds, settings. One engine for every test |
| `diary_entries` | Daily topic, central lesson, evidence |
| `App\Ai`, `App\AcademicCalendar`, `Ops::RIGHTS`, `Ops::POLICIES`, `config/menu.php`, `App\Reports`, `nsubeb:demo-seed` | New entries |

## 5. New tables and why

| Table | Why an existing table will not do |
|---|---|
| `learner_options` | Nothing records the option a learner takes in a choice group |
| `mark_batches` | An upload or scan must wait for confirmation, and its image is kept as evidence |
| `private_files` | One private store for question pictures, lesson files, evidence and mark sheets. `lesson_files` and `private_images` each belong to one module |
| `subject_developers` | Who may write central content, for which subject, class and dates |
| `scheme_items` | Topics by week and day, for every session. `scheme_weeks` belongs to one term of one session |
| `learning_items` | Central lessons and videos. `course_lessons` belongs to a school course |
| `item_supplements` | A school's additions, kept apart from the central lesson |
| `learning_progress`, `learning_activity` | What a learner opened, finished or watched, and the days of the streak |
| `cbt_targets`, `cbt_extra_time`, `cbt_answers`, `cbt_events`, `cbt_transfers` | Classes and areas of a test, extra minutes, one saved answer per question, integrity log, and a key that makes a second transfer impossible |
