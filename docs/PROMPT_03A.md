PHASE 3A — Modern admin shell (design, navigation, branding, dashboards).
Work only inside C:\xampp\htdocs\NSUBEB\NSUBEB\portal. The parent KEMIS folder is read-only.

STEP 0: Save this entire prompt, unchanged, as portal\docs\PROMPT_03A.md.
Read portal\docs\NSUBEB_ARCHITECTURE_BRIEF.md (sections 34, 44, 45), the roadmap Step 3,
PHASE2_REPORT.md, AGENTS.md and CLAUDE.md.
Rules still apply: tests only on nsubebtest, nothing destructive on nsubebdev, back up
before migrations, no passwords in any file, no CDN links (vendor every asset locally).
The reporting toolkit (PDF/Excel/charts framework) is NOT part of this phase; it is Phase 3B.

PART A — Inspect before building
1. KEMIS backend UI: find its admin layout, sidebar, top bar, cards, tables, forms, modals,
   alerts and login page, and the CSS/JS/fonts/icons used (framework, theme name, version).
   Determine whether it is a commercial/licensed template and whether we may reuse it here.
2. Portal UI: list every admin Blade layout, view and partial, the current CSS approach and
   build pipeline (if any), and every admin route grouped by module. Identify the public
   website views so they are left alone.
3. Write findings and your design decision to portal\docs\PHASE3_UI_INVENTORY.md before
   changing anything.

DESIGN DECISION
- If the KEMIS theme is licensed for reuse AND can meet every requirement below (including
  dark mode and the collapsible sidebar), adapt it.
- Otherwise build our own modern design system meeting the requirements below. Do not
  ship a half-converted old theme. State which path you took and why.

PART B — Design system (the look I expect)
A modern, clean government dashboard, comparable to current premium admin templates.
1. Layout
   - Fixed LEFT sidebar, full height: state logo and short name at top; menu grouped into
     labelled sections with an icon per item; active item clearly highlighted; nested
     items expand/collapse with smooth animation; user card (name, role, unit) at bottom.
   - HAMBURGER button in the top bar:
     * Desktop (>=1024px): toggles the sidebar between full width (~260px) and a slim
       icon-only rail (~72px). In rail mode, hovering an icon shows a tooltip with the label
       and a flyout for nested items. The choice is remembered per user.
     * Tablet/phone (<1024px): sidebar is hidden; the hamburger opens it as an off-canvas
       drawer over a dimmed backdrop; tap backdrop, swipe or press Esc to close.
   - Top bar: hamburger, page title/breadcrumb, global search box (searches menu items
     for now), unit switcher (see PART C.3), light/dark toggle, notifications bell only if
     notifications exist in the portal, user menu (My account, Return-to-account when
     impersonating, Sign out).
   - The Phase 2 impersonation banner sits above the top bar on every page, in a strong
     warning colour readable in both themes.
2. Light and dark mode
   - All colours come from CSS custom properties (design tokens) for both themes; no
     hardcoded colours in views.
   - Toggle in the top bar: Light / Dark / System. Default System (prefers-color-scheme).
     The choice is stored per user server-side and applied before first paint (no flash
     of the wrong theme).
   - Both themes meet WCAG AA contrast for text, tables, badges and form controls.
   - Branding colours (PART D) feed the tokens in both themes.
3. Components (build once, reuse everywhere as Blade components):
   page header with actions, stat card (figure, label, trend/sub-label, link), card, data
   table (striped/hover, sticky header, responsive horizontal scroll, empty state),
   filter bar, tabs, buttons (primary/secondary/danger/ghost, loading state), form inputs,
   selects, checkboxes, radio, date input, file upload, inline validation messages,
   alerts, toasts, modal and confirm dialog, badge/status pill, avatar, pagination,
   breadcrumb, skeleton loader, empty state with icon and action.
4. Typography and icons: vendor a professional open-licence font (e.g. Inter, OFL) and an
   open-licence SVG icon set (e.g. Lucide or Tabler, MIT). Record licences.
5. Assets: if the portal has a build pipeline, use it; compiled CSS/JS must live in
   public\ so production needs no Node. Keep JavaScript small and presentational only;
   all permission logic stays on the server.
6. A UI kit page (/ui-kit, requires an admin permission) showing every component in both
   themes, so I can review the design in one place.

PART C — Navigation as data
1. One menu definition (config file or table; justify the choice) where each item has
   section, label, icon, route, order, optional parent, and a required permission code.
   An item shows only if Registry::units(user, code) is not empty. Route-level server
   checks stay as they are; menu visibility is cosmetic.
2. Sections follow brief section 34 (Headquarters, LGEA, School, Teacher, Learner),
   all derived from the same definition through permissions. Never show a link to a page
   that does not exist; keep planned items in the definition as disabled entries, hidden
   from users.
3. Users with assignments at several units get a unit switcher that sets the dashboard
   context only. It must never widen server-side scope.

PART D — Branding as configuration
In Configuration Centre (references.manage or a new branding permission) HQ can set:
state name, board name, short name, logo, favicon, primary and accent colours, report
header lines, report footer text, default signatory title. Store as data; validate uploads
(type, size); serve the logo through the existing private/media mechanism. Layout and login
read from it. Seed Demo State branding (synthetic logo you generate, e.g. a simple SVG crest
with "DEMO SUBEB") in nsubeb:demo-seed, idempotently.

PART E — Move pages and build dashboards
1. Move EVERY existing admin page onto the new layout and components. List any page not
   moved and why. Do not break any existing form or action.
2. Restyle the login page to match (split layout: branding panel + form), supporting
   both themes.
3. Role dashboards on the new design for HQ, LGEA, school, teacher and learner:
   a small number of meaningful LIVE figures each (no wall of cards), each linking to the
   existing page that lists the underlying records. Figures must be scoped by
   Registry::units. Where a figure depends on Phase 4+ data (arms, placements), show
   "Available after academic setup" instead of a fake number. Never fabricate figures.
4. Public website: keep its own layout; fix only real bugs and list them.

PART F — Tests (business outcomes)
- Menu: hq.admin, dn.admin, dps.head, dps.teacher1 and learner1 each get the expected
  sections; no rendered link returns 403/404 for that user; an item disappears when its
  permission is revoked in /access, without code change.
- Unit switcher cannot widen scope.
- Theme preference persists per user and is applied server-side on next page load.
- Branding change (name, colour) appears in the layout and login without code change.
- Dashboard figures for dn.admin never include Demo South data.
- Impersonation banner is present on every admin page while impersonating.
- Full suite on nsubebtest: exact numbers. Nothing previously passing may fail.

PART G — Review materials
Into portal\storage\review\phase3a\ save screenshots IF you have a working way to take
them (headless browser available locally); otherwise skip and say so — do not fake them.
Write portal\storage\review\phase3a\README.md listing the exact URLs to open.

PART H — Documentation
Update AGENTS.md, CLAUDE.md, HANDOVER_CURRENT.md, DELIVERY_CHECKPOINT.md,
CONFIGURATION_REGISTER.md (branding, menu definition, theme preference) and
PRODUCTION_READINESS_REGISTER.md. Add to AGENTS.md and CLAUDE.md:
"All admin pages use the admin layout and shared Blade components. No hardcoded colours;
use design tokens. All new reports will use the reporting toolkit (Phase 3B)."

PART I — Leave it ready for me to log in
1. Run php artisan nsubeb:demo-seed on nsubebdev (idempotent).
2. Ensure the dev database on 3387 and the portal on http://127.0.0.1:8013 are running.
3. Do NOT run nsubeb:demo-passwords; I run it myself.
4. Print the exact commands to start the database and the server next time.

OUTPUT
Write portal\docs\PHASE3A_REPORT.md, max 1,100 words:
1. KEMIS UI findings, licence, and design decision (adapted KEMIS or new design, why)
2. Design system: tokens, themes, components, font and icon licences
3. Sidebar and hamburger behaviour as implemented (desktop rail, mobile drawer, persistence)
4. Menu definition: where it lives and how permissions drive it
5. Pages moved / not moved (with reasons)
6. Branding settings implemented
7. Dashboards: figures shown per role and their source
8. Tests added (names, pass/fail) and full-suite result (exact)
9. Deviations from this prompt and why
10. Browser check steps: for hq.admin, dn.admin, dps.head, dps.teacher1 and learner1,
    the exact pages to open and what I should see, including collapsing the sidebar,
    resizing to phone width, switching Light/Dark/System, and the /ui-kit page.
11. Startup commands
Print the full report in your reply. Do not claim anything you did not run.
