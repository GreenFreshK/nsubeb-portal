# Nasarawa sample data: expected state

Replaces `DEMO_STATE_EXPECTED.md` (Phase 4A, 18 December 2026). `nsubeb:demo-seed` produces exactly the counts below on top of the base seed. A second run changes nothing. `tests/Phase4ATest.php` reads the table in the **Counts** section and compares it with `DemoSeed::counts()`, so update this file whenever the seed changes.

All people are synthetic and tagged `people.extra.sample = true`. They show a **SAMPLE DATA** badge, and the dashboard shows a notice while any of them exist. LGEA and school names are real; each school is marked "To be confirmed by NSUBEB" with a source note and a provisional code. `nsubeb:sample-purge` retires every sample person before go-live.

## Counts

| Key | Count | Meaning |
|---|---|---|
| `lgeas` | 13 | Active LGEA units `LGEA-<LGA>` (one for each of the 13 LGAs) |
| `schools` | 13 | Active schools `NS-<LGA>-<nnn>` |
| `users` | 24 | Sample accounts @demo.nsubeb.invalid (21 office, school and KEMIS, 3 learners) |
| `active_users` | 24 | Sample accounts that are active |
| `assignments` | 28 | Live role assignments of the sample accounts at HQ, LGEA and school units |
| `people` | 240 | Sample-tagged people, not archived |
| `learners` | 205 | Sample learners (40 of them were in class at Lafia East in 2025/2026, for trying promotion) |
| `staff` | 35 | Sample staff (8 with logins, 27 without) |
| `open_enrolments` | 200 | Current enrolments that are open (4 are withdrawn, 1 dropped out) |
| `postings` | 35 | Current staff postings |
| `placements` | 51 | 12 in Primary 4A at Central Pilot; at Lafia East 30 still in their 2025/2026 class and 9 of Primary 3 moved to 2026/2027 |

## Per school

| Code | School | LGEA | Type | Learners (F/M, withdrawn) | Staff |
|---|---|---|---|---|---|
| NS-AKW-001 | Akwanga Pilot Primary School | Akwanga | Primary school with ECCE | 5/5, 0 | 2 |
| NS-KEF-001 | Kofar Hausa Primary School | Keffi | Primary school with ECCE | 8/8, 1 | 4 (head, teacher, 1 teacher, 1 clerk) |
| NS-KEF-002 | Yelwa Primary School | Keffi | Primary school with ECCE | 5/5, 0 | 2 |
| NS-KEF-003 | Ibrahim Barde Nursery and Primary School | Keffi | Primary school with ECCE | 5/5, 0 | 2 |
| NS-LAF-001 | Lafia East Pilot Primary School | Lafia | Primary school with ECCE | 28/28, 2 | 4 |
| NS-LAF-002 | LGEA Primary School Ombi Anzaku | Lafia | Primary school with ECCE | 5/5, 0 | 2 |
| NS-LAF-003 | TA'AL Modern Nursery and Primary School | Lafia | Primary school with ECCE | 5/5, 0 | 2 |
| NS-KRU-001 | Central Pilot Primary School, New Karu | Karu | Primary school with ECCE | 3 with logins + 12/12, 1 | 5 (head, teacher, 2 teachers, 1 clerk) |
| NS-KRU-002 | LEA Primary School Nyanya-Gwandara | Karu | Primary school with ECCE | 5/5, 0 | 2 |
| NS-KRU-003 | Government Junior Secondary School Koroduma | Karu | Junior Secondary School | 8/8, 1 | 4 |
| NS-DOM-001 | LGEA Primary School Alwaza | Doma | Primary school with ECCE | 5/5, 0 | 2 |
| NS-DOM-002 | Government Junior Secondary School Owaza | Doma | Junior Secondary School | 5/5, 0 | 2 |
| NS-NAS-001 | LGEA Primary School Amaku | Nasarawa | Primary school with ECCE | 5/5, 0 | 2 |

School types (Phase 4A, owner list of 19 December 2026): ECCE, Primary school without ECCE, Primary school with ECCE, Junior Secondary School. Every other type is deleted when unused. Basic school and the QA practice types are still used by retired DEMO, DEV and QA schools and school history, so they stay inactive and are not listed.

Awe, Keana, Kokona, Nasarawa Eggon, Obi, Toto and Wamba LGEAs have no schools yet. Their empty states are intentional.

## Accounts (passwords only from `nsubeb:demo-passwords`, run by the owner)

| Login | Role | Unit |
|---|---|---|
| hq.admin | SUBEB Administrator | HQ |
| hq.emis | EMIS Officer | HQ |
| hq.officer2 | Academic Standards Officer (no calendar.reopen) | HQ |
| lafia.admin, keffi.admin, karu.admin | LGEA Administrator | Lafia, Keffi and Karu LGEA |
| cpk.head, cpk.teacher | Head teacher and school administrator; teacher | Central Pilot Primary School, New Karu |
| lep.head, lep.teacher | as above | Lafia East Pilot Primary School |
| khp.head, khp.teacher | as above | Kofar Hausa Primary School |
| gjk.head, gjk.teacher | as above | GJSS Koroduma |
| kemis.lead, kemis.agent | KEMIS customer service lead; KEMIS customer service | HQ (customer service only) |
| cpk.learner1–3 | Learner | Central Pilot (Primary 4A) |

All logins end in `@demo.nsubeb.invalid`.

## Academic calendar

| Session | Status | Terms |
|---|---|---|
| 2025/2026 | Closed | First: vacation 12 Dec 2025, resumes 5 Jan 2026; Second: vacation 2 Apr 2026, resumes 20 Apr 2026; Third: vacation 24 Jul 2026, resumes 14 Sep 2026 (all closed) |
| 2026/2027 | Open, current | First: vacation 18 Dec 2026, resumes 11 Jan 2027 (open, current); Second: vacation 9 Apr 2027, resumes 26 Apr 2027 (planned); Third: vacation 23 Jul 2027, resumes 13 Sep 2027 (planned) |

A session has only a name. A term has only its vacation date, the date the next term resumes and times school opened (blank in the seed, so the computed working days are shown). Internally a term runs from the previous term's resumption date to its own vacation date; the earliest term (2025/2026 First Term) has no previous term, so the seed records its start as 15 Sep 2025 (`AcademicStandards::FIRST_TERM_STARTS`).

## Retired fixtures

DEMO-* and DEV-* units, every unit below them and their users who have no other live assignment are set inactive; nothing is deleted. QA sessions left by earlier tests that overlap the real calendar are set inactive too. On nsubebdev the first Phase 4A run reported the counts recorded in `docs/PHASE4A_REPORT.md`.

## Subject classifications (18 December 2026)
- Two classifications: Core (`subject-category-core`) and Optional (`subject-category-optional`).
- On dev: 18 Core and 13 Optional subjects; no active subject is unclassified. Optional = French, Arabic and every member of a choice group.
- The current session and term are chosen by the seed only on a first run; later runs keep what HQ chose in the calendar.
- Since 19 December 2026 nsubebdev differs from this file: 2025/2026 is current and 2026/2027 is planned and empty, for the owner's promotion test. Running the seed there now would open 2026/2027 again.

Religions (catalog type religion, from db:seed): Islam and Christianity only (owner, 19 December 2026). Sample learners have none recorded. The EMIS Officer role can admit learners since 19 December 2026.

Reasons (from db:seed, changed at /promotion-reasons): 11 for dropping out, 8 for repeating. The two sample learners who repeat Primary 3 have "Low results".

Certificates: the seed gives none. Primary and JSS give a certificate when a learner is marked as graduated; ECCDE does not until headquarters switches it on at /certificate-design. Certificates of sample learners carry "SAMPLE. Not a real certificate."

Staff (since 20 December 2026): every sample member of staff has a user ID (STF/...) and a login. The ones with an email account keep their password and have an empty record, to be filled in by hand. Of the others, one in five has an empty record, one in five a half-filled one, and the rest are filled in with made-up details (`php artisan nsubeb:staff-logins --sample`, also run by the seed). No record is marked as checked.

## Marks and e-learning samples (20 December 2026)

Made by `App\Seeding\LearningSeed`, part of `nsubeb:demo-seed`. In the test environment they need the option `--learning`. `tests/LearningSeedTest.php` runs the seed twice and checks these counts. Questions and lessons are original; their text is in `resources/samples/elearning/`, the diagrams are drawn by `App\Seeding\Diagram`.

| Sample | Count |
|---|---|
| Subject developers | 2 accounts, 6 assignments (dev.maths and dev.english, each for Primary 1, Primary 4 and JSS 1) |
| JSS 1A learners at NS-KRU-003 | 10, each with a Nigerian language chosen |
| Topics by week and day, First Term, weeks 1 to 4 | 120 (20 for each class and subject) |
| Published questions | 256: P4 Mathematics 42, P4 English 45, JSS1 Mathematics 41, JSS1 English 46, P1 Mathematics 41, P1 English 41 |
| of these with LaTeX | 22, 10, 22, 11, 16, 0 |
| of these with a picture | 6 in each set of P4 and JSS1, 9 in P1 Mathematics, 11 in P1 English; all five types in each |
| Published lessons | 60 (weeks 1 and 2) |
| Video lessons | 30 drafts for week 1, "Awaiting upload", no address |
| Practice tests | 12 (two for each class and subject) |
| Practice attempts | 5 |
| Assessed tests | 2: the P4 Mathematics assignment (CA 2, open for 30 days after the seed) and the SUBEB JSS1 English test (CA 1, closed) |
| Assessed attempts | 10 (2 and 8) |
| Transfers into result sheets | 1 (JSS 1A, 8 scores) |
| P4 Mathematics marks typed; P4 English marks from one Excel file | 20; 24 |
| Teacher's note beside a central lesson; topic taught with a PDF | 1; 1 |
| Streak of cpk.learner1 | 6 days, ending the day before the seed ran |

More accounts: dev.maths, dev.english, gjk.learner1, gjk.learner2 (JSS 1A). With them the seed has 26 accounts.

Topics, lessons and practice belong to First Term. The marks and the two assessed tests go into the term that is open when the seed runs, because a closed term takes no scores. On nsubebdev that is Third Term 2025/2026.

**E-library and school course** (`App\Seeding\LibrarySeed`, also part of `nsubeb:demo-seed`; text in `resources/samples/library/books.txt`, all original): 10 published books (6 text, 4 PDF; "Ten Ways to Start a Lesson" is for staff only), added by hq.officer2, who holds the library-officer role for this, and approved by hq.admin. One approved course, "Reading club", for Primary 4A of Central Pilot: 2 lessons and 1 homework.

**One learner to try everything with.** `php artisan nsubeb:demo-learner {user ID}` (development only, safe to repeat) prepares one learner who has a class: class subjects if the school has none, subject options, a class teacher and a head from the school's sample staff, marks, behaviour ratings and comments, and two open examinations (Mathematics and English Studies, 20 questions, 30 minutes, 2 attempts, 14 days). The Exam marks of those two subjects stay empty until the teacher transfers them. On nsubebdev it was run for James Okafor, STU/2026/AKW-API/00011, Primary 1A at Akwanga Pilot Primary School: 25 marks. These come on top of the counts above.

**Customer service** (`App\Seeding\SupportSeed`, also part of `nsubeb:demo-seed`): 5 invented chats. Waiting: Zainab Abubakar (cpk.learner1) and the guest Comfort Audu. Open with kemis.agent: Yakubu Haruna Adamu (cpk.teacher). Finished with stars: the guests Danjuma Eze (5) and Lami Ogah (4). They are made once and are not changed when the command runs again.

**Shared lesson notes** (`App\Seeding\NoteSeed`, also part of `nsubeb:demo-seed`; original texts in `resources/samples/notes`): 5 notes for Primary 4 in the open term, only where the filled-in sample schools (SMP-) exist. Official: "Fractions of a group of objects" (5 ratings, 5 uses). Published: "Fractions with folded paper" (cpk.teacher) and "Writing a letter to a friend". Waiting for SUBEB: "Describing a place I know". Waiting for cpk.head: "Telling the time to five minutes". In the test database the count is 0.

**Political wards:** 147, from `resources/wards.php`. Sample schools are placed one in a ward as far as they go; the places are made up.

## Management staff (outside the test database)

Away from the tests the seed also adds 150 sample management staff: 33 at headquarters and 9 in each of the 13 LGEAs, all tagged as sample. On nsubebdev the 33 at headquarters were retired on 21 December 2026 at the owner's request (C41); headquarters now has the two real officers the owner named, and the seed does not add sample staff to a department that ever had a posting. Headquarters gets no sample directors, because the website shows the real ones. The website content is not part of the seed; it is loaded once with `nsubeb:website-content`.

## Real schools on dev (21 December 2026)

The development database no longer holds the sample schools above: on owner instruction the 143 sample schools were closed (nothing deleted) and NSUBEB's own list of 1,377 public primary schools was loaded with `nsubeb:school-list` (codes `NSB-<LGA>-<nnnn>`, 500 with a ward suggested from INEC's 2015 polling units, still to be confirmed at /wards). `nsubeb:demo-seed` now refuses on dev; the counts above stay true on the test database, where tests seed inside their transaction.

Sample people in the real schools come only from `nsubeb:demo-fill --real` (run 21 December 2026, all 1,342 schools still empty; Keffi's 35 had been filled first):

| What | Count |
|---|---|
| Real schools with sample learners | 1,377 |
| Sample learners (current enrolments) | 87,393 |
| Sample staff posted in real schools | 7,611 |
| Board addresses held by sample school staff | 0 |

All are tagged `extra.sample = true` and are retired in one step by `nsubeb:sample-purge`. School-level sample logins of the closed schools (cpk.head, cpk.teacher, lep.head and others) are switched off; HQ and LGEA logins remain.

## School register on dev (21 December 2026, C50)

The earlier list and its sample people are retired. Dev now holds the 1,808 schools of NSUBEB's register (`nsubeb:school-register --retire-others`) and no sample learners or staff: the only active people are the two headquarters officers. The demonstration office accounts still sign in. The counts above remain true on the test database only.

## Sample school logins (C52, 22 December 2026)

- LGEA Primary School Fadama Bauna North (25080143, Lafia): 2 sample staff (head teacher, Primary 4 class teacher) and 1 sample learner in Primary 4, session 2025/2026. Nothing else on dev is sample.
- Plus 13 sample role logins: 6 at HQ, 4 at LGEA Lafia, 3 more at Fadama Bauna North (C52).
- Primary 4 at Fadama Bauna North (C53): 8 class subjects, 2 published videos (Bunny), 4 teacher lesson plans, 6 practice tests (English, Mathematics, Basic Science and Technology).
