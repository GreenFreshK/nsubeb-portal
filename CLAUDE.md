# Claude Code instructions for the NSUBEB portal

Read these before doing anything, in this order:

1. `AGENTS.md`: the standing project rules. They apply to Claude sessions too. Never remove or replace that file.
2. `docs/subeb/DELIVERY_CHECKPOINT.md`: the last verified checkpoint and the exact next task.
3. `docs/subeb/HANDOVER_CURRENT.md`: the current state, how to run things, and the open issues.
4. `docs/subeb/DYNAMIC_CONFIGURATION_STANDARD.md` and `docs/subeb/CONFIGURATION_REGISTER.md` before adding any module.

Standing rules, summarised from AGENTS.md and the owner's handover of 17 December 2026:

- Work only inside `portal/`. The parent folder holds the KEMIS reference application. Read it, never change it.
- Use synthetic data only. Real-data onboarding, public deployment, paid services and destructive operations need the owner's approval.
- Everything operational must be configurable through an authorised UI with stable codes and history. Any fixed value needs a justification in CONFIGURATION_REGISTER.md.
- The database is the dedicated MariaDB at 127.0.0.1:3387, database `nsubebdev`, data directory `storage/phase5-db`. Keep `storage/dev-db` offline. Never administer the shared XAMPP services.
- Take a verified backup with `php tools/phase5b-db.php backup` before any migration. Then migrate with `php tools/phase5b-db.php migrate` and seed with `php artisan db:seed --force`.
- Run tests with `php vendor/bin/phpunit`. phpunit.xml points them at `nsubebtest` and every test refuses any other database. Refresh the test copy with `php tools/test-db.php refresh`. Migrate it with `DB_DATABASE=nsubebtest php tools/phase5b-db.php migrate`.
- Do not claim a test, browser workflow or feature passed unless it was actually run.
- After each milestone, update DELIVERY_CHECKPOINT.md, HANDOVER_CURRENT.md, the requirements matrix (08) and the configuration register.

All work happens inside portal/. The brief, roadmap, phase prompts and phase reports live in portal/docs/. The parent KEMIS folder is a read-only reference.

Key documents: `docs/NSUBEB_ARCHITECTURE_BRIEF.md` (requirements), `docs/NSUBEB_PROMPT_ROADMAP.md`, phase prompts `docs/PROMPT_NN.md`, phase reports `docs/PHASE*_*.md`, including the Phase 1 audit in `docs/PHASE1_AUDIT_FULL.md` and `docs/PHASE1_AUDIT_SUMMARY.md`.

All work happens inside portal/. The brief, roadmap and phase reports live in portal/docs/. The parent KEMIS folder is a read-only reference.
Tests run only on nsubebtest. Never on nsubebdev.
Every phase extends nsubeb:demo-seed so the owner can log in and verify the phase.

All admin pages use the admin layout and shared Blade components. No hardcoded colours; use design tokens. All new reports will use the reporting toolkit (Phase 3B).
The menu is defined in config/menu.php (visibility by permission code). Branding is the definitions family "branding". Interface preferences are in users.preferences. If port 3387 or 8013 is down, start them with the commands in docs/subeb/HANDOVER_CURRENT.md.

Phase 3B: the look follows the KEMIS reference screenshots in docs/reference/kemis, recreated in our own CSS (never GRIYA files). Fonts are Poppins and icons Lucide, both vendored. New reports: extend App\Reports\Definition, render the ReportResult, and add the export buttons with `<x-export-buttons>`. When the seed changes, update docs/SAMPLE_DATA_EXPECTED.md.

Phase 4A: academic standards are HQ-only pages under /standards (App\Standards). Every new write path in an academic module must call `App\AcademicCalendar::assertWritable` (or `assertDayWritable`). Standards are versioned definitions. Grading systems (App\Grading) and result formats (App\ResultFormat), one per education level, are used as soon as they are saved (a format waits for the next session once the session is closed or has results), with no date or second officer (owner decisions, 19 December 2026). Read a result sheet's scheme only through `App\Results::scheme`. A result format belongs to sessions, and no later change may reach an old session: anything new a report card reads from a setting must also be locked by `Results::lockOld`. Sample people are tagged `extra.sample = true`; never run nsubeb:demo-seed directly on nsubebtest (tests seed inside their transaction), and never run nsubeb:demo-passwords (the owner runs it).

Marks and e-learning (20 December 2026): write scores only through `App\Marks::write`. Run attempts only through `App\Attempts`, and list tests for a learner only through `App\Cbt::visible`. A page or JSON for a learner never holds a correct answer before the attempt is handed in. Practice never writes a score; an assessed test fills one column, once for each class (`cbt_transfers`). Central content goes through `App\Content` (writer and publisher are never the same person); what a teacher adds is an `item_supplements` row and never changes the central lesson. Keep files in `App\PrivateFiles`. Sample questions and lessons are original: never copy from WAEC, NECO, BECE or any published paper. Import layout: docs/CBT_IMPORT_FORMAT.md. Names of new settings go in .env.example, values only in .env.

Shared notes, offline app and wards (20 December 2026): the official shared note is chosen only by App\SharedNotes::choose. What a device may keep is decided in App\Offline; a page or JSON for a device never holds an answer or an assessed test; a video reaches a device only when the learner downloads it (/learn/video/{root}/offline, App\Learn::offlineVideo) and stays there at most Offline::videoDays (policy offline_video_days, at most 7; owner decision, 22 December 2026), and a request with X-Offline-Save must not be counted as reading. A form that may wait without internet carries data-offline and its route must accept a repeat through App\Http\OfflineReplay. The table "zones" holds the political wards (resources/wards.php, page /wards); screens say "ward".

Public website (20 December 2026): content is edited at /admin/website and stored through App\Publishing; never write real names or texts into a view. The site uses only public/site/site.css and no inline styles. Official content is in resources/website and is loaded once by nsubeb:website-content. Never change the face or body in a picture of a real person.

Staff email (21 December 2026): every email goes out through App\Mailer (frame, cleaning, Brevo); staff addresses are made and changed only through App\StaffEmail, and a Board address is never given twice. The Brevo key lives only in .env.

Bell and windows (21 December 2026): notifications go only into App\Notices (the bell), never onto the dashboard. No alert, confirm, prompt or beforeunload: use Ask, AskText, Tell and Unsaved from public/ask.js. Every PDF goes through App\Branding::stamp and every report workbook through Branding::sheets (Powered by KEMIS, www.kemisng.com).

Real schools (21 December 2026): the schools on dev are NSUBEB's register with official codes, loaded with nsubeb:school-register (it replaced the earlier nsubeb:school-list); the sample schools are closed and nsubeb:demo-seed refuses on dev. Sample people in real schools come only from nsubeb:demo-fill --real, are tagged sample, and staff among them never get a Board address. Every download asks first through public/ask.js; never add a download that skips it.

Pictures, files and videos (22 and 26 December 2026): keep every picture and every file (PDF, document, sound) only through App\Images (Cloudinary when set in .env, else the disk); never write a picture or a file with Storage directly; nothing is kept on the server. Videos go to Bunny through App\Bunny. Keys live only in .env.

Learning centre (26 December 2026): a learner reads a PDF only in the in-app reader (/learn/read/{id}, App\Learn::reader); never link a learner to /learn/file for a PDF and never add a download of a learning file for learners. Videos come only from Bunny (owner decision, 26 December 2026: no YouTube links) and play through App\Bunny::embed. The one offline download is App\Offline::pack (pages, PDFs, practice, videos) for offline_days. Start the dev database only with tools/start-database.cmd (its own window) and stop it with tools/stop-database.cmd; never start it from a session or window that may close.
