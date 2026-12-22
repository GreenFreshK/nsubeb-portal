# Phase 3A report: modern admin shell

17 December 2026. Only commands actually run are reported.

## 1. KEMIS UI, licence and decision
- **KEMIS theme.** **GRIYA by DexignZone**, a commercial ThemeForest template on Bootstrap and jQuery, loading Google Fonts and cdnjs. The repository holds no licence for it, so reuse cannot be shown to be permitted.
- **Decision: a new design system.** Only layout ideas were taken: sidebar, top bar, cards and tables. Full findings are in `docs/PHASE3_UI_INVENTORY.md`.

## 2. Design system
- **Tokens.** `public/admin.css`, hand-written with no Node pipeline. Every colour is a custom property for `light`, `dark` and `system`.
- **Brand colours.** They come from same-origin `/brand.css`, as the CSP requires. Dark-mode link colours are computed to reach 4.5:1 contrast, and branding saves refuse low-contrast colours.
- **Components** (`resources/views/components/`): 23 Blade components covering every item the prompt lists, plus an `icon` component for the Lucide sprite.
- **Font and icons.** Inter 5.3.2 is **OFL-1.1**. The Lucide sprite (66 icons from lucide-static 1.94.0) is **ISC**, not MIT. Both are vendored in `public/vendor` with their licence files. No CDN is used.

## 3. Sidebar and hamburger
- **Desktop, 1024 pixels and up.** The hamburger toggles between the full sidebar (264 pixels) and a 72-pixel rail. In rail mode, hovering shows a tooltip, and parent items open a flyout. The state is stored in `users.preferences.sidebar` and rendered on the server, so there is no flash.
- **Below 1024 pixels.** The sidebar becomes an off-canvas drawer over a dimmed backdrop. A tap on the backdrop, a left swipe or Esc closes it.
- **Theme.** Light, Dark or System is stored per user and rendered as `<html data-theme>` before first paint.
- **Impersonation.** Preferences stay in the session, and the banner sits above the top bar.

## 4. Menu definition
- **Where.** `config/menu.php`. It is a file because every item maps to a route in code. Visibility is data: each item names a permission code granted in /access.
- **How it is built.** `app/Menu.php` loads the user's held permissions in one query. An item shows when its permission is held, and root items require it at an HQ unit.
- **Sections.** Headquarters, LGEA, School, Teacher and Learner, each with an audience rule: assignment unit kind, a permission, or a linked learner. No rule uses role names.
- **Planned items** are never rendered. **The unit switcher** lists only the user's own assignment units and only sets the dashboard context.

## 5. Pages moved and not moved
- **Moved:** all 46 views that extend `layout`, which is now the shell. Dashboard, login, branding and the UI kit were rebuilt with components; the rest are restyled by the same component CSS.
- **Not moved:** PDF templates (print outputs), `errors/*` (shared with the public site) and the public website. `/operations` remains but is not in the menu.

## 6. Branding
- **Fields.** State name, board name, short name, logo, favicon, primary and accent colours, report header lines (up to 4), report footer and signatory title.
- **Storage.** Versioned `definitions` (family `branding`), managed at `/configuration/branding` under the new permission `branding.manage` at HQ.
- **Images.** PNG, JPEG or WebP, re-encoded to PNG, at most 512 KB for the logo and 64 KB for the favicon. They are served by `/brand/asset/{id}` only while referenced.
- **Login and demo.** Guests see the latest published HQ branding. The demo seed publishes Demo State branding with a generated crest.

## 7. Dashboards
Every figure comes from live queries intersected with `Registry::units`, then the dashboard unit.
- **HQ and LGEA:** authorities (HQ only), schools, staff, learners, class arms and open inspection actions.
- **School:** staff, learners, class arms, notes awaiting review and active cards.
- **Teacher:** my classes, my notes, returned notes and diary entries this week.
- **Learner:** published results, tests available and card status.

Figures needing Phase 4 data, such as class arms and my classes, show "Available after academic setup" rather than a number.

## 8. Tests
`ShellTest`, all passing:
- test_menu_sections_follow_permissions_and_every_link_opens
- test_revoking_a_permission_hides_its_item_without_code_change
- test_unit_switcher_and_preferences_never_widen_scope
- test_theme_and_sidebar_preferences_persist_server_side
- test_branding_change_appears_in_layout_login_and_css
- test_dashboard_figures_are_scoped_and_never_fabricated
- test_impersonation_banner_on_every_admin_page

**Full suite on nsubebtest: 74 tests, 2127 assertions, 0 failures.** Dev `audit_events` AUTO_INCREMENT stayed at 147149 before and after the run.

## 9. Deviations and notes
1. **Existing pages are restyled, not rebuilt.** Their markup was not rewritten into `<x-…>` tags. They use the same component classes.
2. **No signed-in screenshots**, since they need a demo password. Four login screenshots are in `storage/review/phase3a`.
3. **Real bugs fixed**, both found by the new link test:
   - /elibrary crashed for library managers, because `reads` is a reserved word.
   - /elearning refused learners without a class. It now shows an empty state.
4. **Infrastructure.** The 3387 database and the 8013 server were found stopped mid-phase. Both were restarted. That outage revealed the migrate tool exited 0 when it could not connect; it now exits 1. That path was not re-proven against a stopped server.
5. **The bell** counts inbox notices for the dashboard unit; there is no per-user read state. **SVG logos are refused.** The public website is unchanged. Signed-in pages are not browser-verified.

## 10. Browser check steps
First run `php artisan nsubeb:demo-passwords`, then open http://127.0.0.1:8013/login. It should show the green split layout with the DEMO SUBEB crest.
1. **hq.admin:**
   - The sidebar shows the Headquarters section only.
   - The overview shows authorities 2, schools 5, staff 13 and learners 3, plus "Available after academic setup".
   - Press the hamburger to collapse the sidebar to a rail. Hover icons for tooltips and the Roles and access flyout. Reload: it stays collapsed.
   - In the theme menu choose Dark, then reload; then choose System.
   - Open /ui-kit for light and dark panes. Open /configuration/branding, change the short name and publish: the sidebar shows it.
2. **dn.admin:**
   - Only the LGEA section appears.
   - The overview shows schools 3, all in Demo North, and no South schools.
   - Narrow the window below 1024 pixels: the hamburger opens a drawer. Press Esc or tap the backdrop to close it.
3. **dps.head:**
   - School and Teacher sections appear.
   - The overview shows staff 5 and learners 3.
   - No impersonation buttons appear anywhere.
4. **dps.teacher1:** only the Teacher section appears, and the overview shows "My classes: Available after academic setup".
5. **learner1:** the Learner section shows Profile, Published results, Digital identity card, CBT, E-learning, E-library and Notices. E-learning explains that courses appear after class placement.

## 11. Startup commands
Run these in `C:\xampp\htdocs\NSUBEB\NSUBEB\portal`:
```
powershell -ExecutionPolicy Bypass -File tools\phase5-database.ps1
cd public
php -S 127.0.0.1:8013 -t . ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```
Then, in a second terminal in `portal`:
```
php artisan nsubeb:demo-seed
php artisan nsubeb:demo-passwords
```
