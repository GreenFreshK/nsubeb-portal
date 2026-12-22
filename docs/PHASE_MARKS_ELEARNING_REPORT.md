# Marks entry and central e-learning: report

20 December 2026. Local only. Nothing was deployed and only synthetic data was used.

## 1. What was there and what was missing

`CURRENT_STATE_MARKS_ELEARNING.md` has the full list. Result sheets, a plain score form and a small single-answer test module existed. Missing were mark previews, an exempt state, subject options of learners, practice, saving during a test, pictures, maths, review of central content, daily topics and video. All are now built.

## 2. Marks entry

- **Typing:** choose term, class and subject once, then one grid for the class. Columns and maximums come from the result format. Enter and arrow keys move, and marks save by themselves.
- **Excel:** download a locked, filled-in template, upload, see a preview, confirm. One file can hold every subject.
- **Photo:** print a mark sheet, photograph it, correct what AI read, confirm. It is off until NSUBEB approves it at /operations/settings.

From KEMIS only the way of working was reproduced, not its code. Fixed compared with KEMIS: a mark above the maximum is refused, not cut down; missing, zero, absent and exempt stay different; teachers reach only their own classes and subjects; totals are exact; learner names are not written to logs.

## 3. Governance and topics

Headquarters assigns subject developers by subject, class and dates (/content/developers). Content goes from draft to submitted to published. The writer can never publish it. A published item changes only through a new version. Topics are kept by week and day for each curriculum (/content/scheme), so they serve every session.

## 4. Question bank

Five types: one answer, several answers, true or false, short answer, number with tolerance. LaTeX and described pictures work in questions and options. Questions come in by form, .txt, .docx, pasting or AI, always with a preview first. Layout: `CBT_IMPORT_FORMAT.md`.

## 5. Practice

Practice tests belong to a session and can be copied to the next in one step. Learners may repeat them, see every answer explained at the end, and nothing reaches a result.

## 6. Assessed tests

Teachers make tests for their own classes; SUBEB makes them for a class level in the whole state or chosen areas. Each test fills one column. Marks are the share of the test times the column maximum, rounded to the mark step. A transfer happens once for each class, after the test closes. If a mark is already there, the teacher must choose to keep or replace it and give a reason. Approved sheets and closed terms refuse a transfer. A learner who did not sit the test stays missing, not zero.

## 7. Attempts and who may sit

One engine runs both kinds. The server keeps the time, allows one open attempt, saves each answer and hands in late attempts by itself. If the connection drops, answers wait on the device. Correct answers never reach the browser before hand-in. Class, arm, subject, subject option, area and session are checked on every request.

## 8. Progress and streak

Learners see topic mastery, what to do next, scores and an activity calendar. Days follow Lagos time. Badges come at 3, 7, 14 and 30 days.

## 9. Lessons

Teachers read the central lesson, add their own note for a class, start a lesson note from it and mark the topic as taught, with a PDF as evidence. The central lesson never changes. Coverage reports run from class to state.

## 10. Video

Bunny Stream is ready to connect but **has never been tried against the real service**. Without keys the pages say "Video storage not configured".

- Create: bunny.net/docs/reference/video_createvideo
- Upload: bunny.net/docs/reference/tus-resumable-uploads
- Webhook: bunny.net/docs/stream-webhook
- Signed playback: bunny.net/docs/stream-embed-token-authentication, docs/stream/player.md
- Watch events: docs/stream/playback-api.md

Names for .env: `BUNNY_STREAM_LIBRARY_ID`, `BUNNY_STREAM_API_KEY`, `BUNNY_STREAM_CDN_HOSTNAME`, `BUNNY_STREAM_TOKEN_KEY`, `BUNNY_STREAM_WEBHOOK_KEY`. Webhook address: `/webhooks/video`.

## 11. Sample data

On nsubebdev, after verified backups `storage/app/private/restore5b8bb2e96d7a.sql` and `restore5bfadfc50cc3.sql`, for Primary 1, Primary 4 and JSS 1:

| Sample | Count |
|---|---|
| Daily topics | 120 |
| Published questions | 256, all five types and at least 6 pictures in each of the six sets; 10 or more with LaTeX in each, except Primary 1 English, which has none |
| Lessons; videos awaiting upload | 60; 30 |
| Practice tests; assessed tests | 12; 2, and 2 examinations for James Okafor |
| Attempts | 15 |
| Transfers | 1 (8 scores) |
| Marks typed; from Excel | 20; 24 |
| Streak of cpk.learner1 | 6 days |

Accounts, all ending in @demo.nsubeb.invalid: dev.maths, dev.english, hq.officer2 (publishes), cpk.teacher, gjk.teacher, cpk.learner1 to 3, gjk.learner1 and 2. Your promotion decisions were not changed.

At your request James Okafor (STU/2026/AKW-API/00011) has marks, comments and two open examinations, made by `nsubeb:demo-learner`. Shehu Zakari became class teacher and Saratu Obande head teacher of that school.

## 12. Tests

Final full suite, on nsubebtest (`storage/logs/suite-marks-elearning-3.txt`, 29 min 27 s): **206 tests, 5671 assertions, all passed.**

The first full run (205 tests, 5194 assertions) had 6 failures. They led to two corrections: a learner without a class was refused on the tests page, and the "Enter marks" link lost its subject. Tests that expected the older form, role count or menu were brought up to date.

In a real browser (headless Edge, sample accounts) 40 page views gave no server error. A scripted learner took a test with the keyboard, lost the connection, got the answer saved afterwards, reloaded and handed in. The lesson editor, question preview and import preview also worked. Desktop, phone, dark mode and print were looked at; faults found were corrected.

**Not checked:** a real AI service, real Bunny Stream, a paper mark sheet, a real phone, a screen reader, many learners at once.

## 13. Deviations

- Topics and practice use First Term, as asked. First Term is closed on nsubebdev, so sample marks and the two assessed tests are in the open Third Term.
- The practice setting is named `cbt_practice`, not `cbt.practice`.
- "Marks officer" is not a new role. It is anyone with the rights `results.enter` and `classes.all`.
- Videos stay drafts, because a video without a file cannot be published.
- A question with several answers earns all its marks or none.
- Fourteen icons were drawn by hand, because the icon package could not be downloaded.

## 14. Browser checks for you

First run `php artisan nsubeb:demo-passwords`. Open http://127.0.0.1:8013.

**cpk.teacher**
1. Marks entry, Primary 4A, Mathematics. Type 25 in CA 1 (maximum 20): it is refused. Type 15: it is saved.
2. English Studies: download the Excel template, change two marks, upload, check the preview, confirm.
3. Print the mark sheet. Reading it by photo stays off until you approve it.

**cpk.learner1**
1. My Learning shows 6 days in a row.
2. Practice, "Mathematics: weeks 1 and 2": answer, hand in, read the explanations. The streak becomes 7.
3. My progress: look at topics and the calendar.
4. Tests: take the Mathematics assignment.

The streak is 6 only on 20 December. Without activity that day it starts again.

**gjk.learner1**
1. Practice, "Mathematics: quick practice": fractions and powers look like real maths.
2. Tests: open the result of the English Studies test. It shows the score, not the answers.

**dev.maths**
1. Central questions, Bring many: download the sample text file, upload it, save the ticked questions.
2. My content: tick them and send for review.

**hq.officer2**
1. Review and publish: open a question, then publish or return it with a comment.

**Transfer of scores**
1. cpk.teacher: CBT, Mathematics assignment, "Close now".
2. Results, then transfer. Learners with a CA 2 mark already are shown: choose keep or replace and give a reason.
3. The same transfer cannot be done twice. gjk.teacher shows one already finished.
