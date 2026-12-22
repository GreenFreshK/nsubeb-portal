# Phase 5C local browser acceptance

All 26 numbered workflows are pending. No browser form workflow passed during Phase 5C. The isolated Chrome DOM diagnostic terminated during GPU startup. Leave sandboxing enabled. HTTP and PHPUnit evidence is separate.

## Start on Windows
Use PowerShell terminals in C:\xampp\htdocs\NSUBEB\NSUBEB\portal. Use the existing local .env. Never use the preserved dev-db, port 3306 or a public network address.

1. Check port 3387 with `netstat -ano | Select-String ':3387 .*LISTENING'`. If already running, skip startup. If stopped run `& .\tools\phase5-database.ps1` where local script policy allows. When scripts are restricted, use the equivalent command below in the portal directory after confirming the existing storage\phase5-db\mysql directory. Do not change the machine execution policy.
2. If http://127.0.0.1:8013/login already works, use it. Otherwise run `php artisan serve --host=127.0.0.1 --port=8013`. Keep the window open.
3. In another terminal run `php tools/import-worker.php`. Ctrl+C stops the worker. Restart with the same command. For scheduled moves run the loop below in a third terminal. Run `php tools/expiry-notices.php` daily if testing expiry events.
4. Open a separate private browser window per role or sign out between users. Run `php tools/manual-access.php platform` from an interactive terminal. This rotates only that synthetic account's password and prints the temporary login locally. Repeat individually with the aliases below. Never redirect output, photograph credentials or reuse a password. Close the terminal after use. The command is guarded to the local synthetic database. It does not expire passwords automatically. Rotate again after tests.
5. Valid and invalid samples are storage\app\private\phase5c-valid.xlsx and phase5c-invalid.xlsx. Run `php tools/manual-samples.php` for fresh admissions before each new run. This overwrites those two sample files. Use optional fields only during this exercise.

Database fallback, only when port 3387 is free and the portal path is correct

~~~powershell
$dir = (Resolve-Path -LiteralPath .\storage\phase5-db).Path
if ($dir -ne 'C:\xampp\htdocs\NSUBEB\NSUBEB\portal\storage\phase5-db' -or !(Test-Path "$dir\mysql") -or (netstat -ano | Select-String ':3387 .*LISTENING')) { throw 'Check dedicated instance' }
Start-Process C:\xampp\mysql\bin\mysqld.exe -WindowStyle Hidden -ArgumentList @('--no-defaults','--basedir=C:/xampp/mysql',("--datadir="+$dir),'--bind-address=127.0.0.1','--port=3387','--skip-name-resolve','--local-infile=0','--log-error=phase5.err')
~~~

Local scheduler

~~~powershell
while ($true) { php tools/structure-due.php; Start-Sleep -Seconds 60 }
~~~

| Alias | Assignment |
|---|---|
| platform | Platform administrator |
| hq | SUBEB administrator |
| authorityqa | Education authority test officer with the existing LGEA administrator role at DEV-A |
| area | LGEA administrator at DEV-A |
| school, other | DEV-A1 and DEV-B1 school administrators |
| teacher | Teacher |
| editorqa | Website content manager |
| deniedqa | Active account with no assignment |

The last two and authorityqa are created if absent by manual-access. For a denied account, denial after login is expected. Paths below start at http://127.0.0.1:8013. Use platform unless another alias is named. Write P or F and an evidence filename on each line. Record build date, browser version, viewport, alias and error text separately. Do not use real records. Use a fresh suffix on names and codes when repeating.

## A. Configuration Centre
Open /registry/configuration. For each type choose Register, Open register, enter Stable code and Name, choose Active and position, then Create.

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|1|Create Group folio_group named Folio programme. Reload and check its code remains stable.|___|
|2|Create Category folio_cat under Folio programme. Create folio_sub under folio_cat. Confirm the two parent labels and both options on Register staff.|___|
|15|Create optional Staff field folio_note, short text, section Verification. Reopen /registry/staff and check the label and spreadsheet header x_folio_note.|___|
|26|After steps 3 and 23 reopen folio_sub, clear Active and save. Verify new registration omits the category, while the earlier profile and dated export retain the original classification.|___|

## B. Organisational hierarchy and inheritance

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|4|Configuration Centre, Org, create folio_office named Folio office. Check /scope under Permitted relationships.|___|
|5|Allow Education jurisdiction as parent of Folio office. At /dashboard create administrative unit FOQA under DEV-A with that subtype. Check the parent in the directory.|___|
|6|Try a second office directly under HQ without permitting that edge. Confirm rejection. At /scope, Scheduled changes and history, try FOQA as its own parent. Confirm rejection.|___|
|7|At /scope inspect HQ, Directory rows, set 17 effective today without lock. Inspect DEV-A then DEV-A1. Reset prior local variations if necessary after recording them. Expect inherited 17.|___|
|8|At DEV-A set Directory rows to 11. Check DEV-A1 inherits 11. Use Reset to inherited to restore 17.|___|
|9|Lock HQ Directory rows at 17. As school visit /scope. Expect no editable locked value and no HQ control. Restore original settings as platform.|___|
|B1|Allow a second valid parent for the test office. Request a future move with reason, cancel it and confirm cancelled state. Request again, approve as hq, wait for due processing and run the scheduler twice. Verify one applied event and changed visibility. Do not alter the Windows clock.|___|

## C. School, staff and learner registration

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|C1|At /dashboard create school FOLIOS1 under DEV-A with a valid classification and geographic LGA. Open /registry/school, search FOLIOS1, Edit school profile and save Open status. Reopen and verify.|___|
|3|/registry/staff, Register staff. Use DEV-A1, Ada FolioQA, born 1980-01-01, official FOLIO-ST1, appointment and commencement 2026-01-01, folio_sub, active teaching, initial posting, regular appointment and a current designation. Fill Verification. Save and record permanent ID.|___|
|10|/registry/learner, Register learner. Enter DEV-A1, Kola FolioQA, birth 2017-01-01, enrolled from 2026-01-01, admission FOLIO-L1 and configured gender. Save without a login and record the ID.|___|
|11|Open Kola, Add guardian. Enter Example Guardian, 00000000000 and a configured relationship. Make primary. Save, repeat the link, verify duplicate rejection.|___|

## D. Academic structures and transfers

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|12|Create a session with a free date range including the placement date, then a term inside it, an education level, child class level and subject. Use the current session if the dates are already occupied. In DEV-A1 school profile Add class Folio A, Offer a subject, then Add teaching on Ada and Add placement on Kola. Check class register before transferring.|___|
|13|On Ada use Request transfer to DEV-B1 with an approved reason and today as effective date. On /registry/staff another authorised officer hq must complete the displayed review and approval stages. Acknowledge at destination with other or the designated receiving officer. Verify unchanged ID and closed previous posting.|___|
|14|Repeat on Kola via /registry/learner. At acknowledgement supply FOLIO-L2. Verify closed previous enrolment, unchanged permanent ID and a single current school.|___|

## E. Templates and notifications

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|16|Create Template group folio_docs and Template category folio_letters under it. At /library open HQ, New version, code folio_letter, title Letter, printable body For {unit}. Add header, footer and two fields in different sections with reverse order. Require a date. Save draft, preview, publish and issue. Verify required date, ordering and branding. Duplicate then publish a new version. Earlier issued text must remain unchanged.|___|
|17|Before transfers create Notice group and child Notice category. At /library configure transfer.request, school administrator, delay zero, body Request {reference} for {unit}. Publish. Trigger step 13. As school open DEV-A1 Inbox. Check a notification appears, mute transfer.request and verify it disappears. As other verify no source inbox access. No external message should be sent.|___|

## F. Spreadsheet imports and recovery

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|18|/registry/learner, Bulk import centre, Learner. Download the template. Upload phase5c-invalid.xlsx, Preview import, download errors. Expect invalid gender codes and no commits. Upload the valid sample next.|___|
|19|Use threshold 100 and the 101-row sample. Copy the progress URL, leave and return. Refresh until review, then stop the worker before confirmation. Confirm once and verify queued state.|___|
|20|While queued disable Allow learner at DEV-A1 as platform. Restart worker. Expect failed status with zero commits. Restore permission and Retry from last commit. Verify 101 completed, then re-upload the same file and verify duplicate rejection. Restore original policies.|___|

## G. Historical reports and exports

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|21|Search staff FolioQA with folio_sub filter and Excel. Verify one staff ID, title, group, correct unit and no confidential values. Check the Codes sheet of a fresh staff import template for the new classifications.|___|
|22|Choose the same filters and PDF. Compare ID, title and group. Search learner FolioManual, export PDF and check every page number and final row count.|___|
|23|Search both registers for FolioQA, set As of to the day before the transfers and select Search. Verify DEV-A1. Repeat for transfer day and verify DEV-B1. Match Excel and PDF. Repeat using an applicable academic period.|___|

## H. Dashboards and security

| ID | Steps and expected result | P/F and screenshot |
|---|---|---|
|24|Staff directory, Configure dashboard and exports. Change title, ordering, chart and period. Save presentation. Check the group distribution, follow its link and compare the filtered list. Repeat at HQ, authorityqa, area and school with the same scope. Restore settings.|___|
|25|Sign in as school, paste the DEV-B1 learner profile URL and try exporting DEV-B1. Expect denial or no rows. Repeat restricted URLs as teacher, editorqa and deniedqa. Verify editorqa retains only approved CMS capabilities. Never capture private tokens.|___|

## I. Desktop and mobile
Repeat configuration, registration, import progress, transfer, history, dashboard and denial screens at 1440 x 900 and 390 x 844. Use normal browser responsive mode. Capture before/after evidence named ID-role-width.png. Check focus order, labels, long dropdowns, keyboard access, errors, scrolling and unreadable clipping. Save only synthetic evidence privately. Desktop ___ Mobile ___ Reviewer ___ Date ___ Defects ___.

Suggested sequence A1-2,15 then B, C, E, D, F, G, H, A26 and I. Any unexpected success on a restricted action blocks acceptance.
