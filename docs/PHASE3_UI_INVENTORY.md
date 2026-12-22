# Phase 3A UI inventory and design decision

Written 17 December 2026, before any UI change. Everything below was read from source.

## 1. KEMIS backend UI (read-only reference, parent folder)
- **Layout:** `resources/views/backend/layouts/master.blade.php`, plus `partials/head`, `header`, `nav-header`, `sidebar`, `footer`, `scripts`, `preloader`, `universal-search`, `impersonation-banner`. Role dashboards are in `partials/*-dashboard.blade.php`.
- **Theme:** `public/backend/assets/css/style.css` declares **"Name: GRIYA, Author: DexignZone"** and points to the author's ThemeForest portfolio. The JavaScript is `deznav-init.js` and `custom.min.js`, the DexignZone "deznav" sidebar. It is built on Bootstrap with jQuery, nice-select, ApexCharts, Chart.js, peity and dotted-map. Icons come from Font Awesome, bootstrap-icons, flaticon, line-awesome, feather, icomoon and material-design-iconic. Fonts are Cairo, Poppins, Open Sans, Montserrat, Roboto and Nunito.
- **CDN use:** `style.css` loads Google Fonts with `@import`, and `head.blade.php` and `scripts.blade.php` load toastr from cdnjs. That breaks the no-CDN rule and the portal CSP.
- **Licence:** GRIYA is a commercial ThemeForest item. The repository holds no purchase code or licence file for it; the only licence files found belong to bundled libraries such as Font Awesome, bootstrap-icons, CKEditor and fullcalendar. A ThemeForest Regular Licence covers one end product, so reuse in a separate government product cannot be shown to be permitted.
- **Fit:** the theme has a dark variant (`scss/layout/version-dark`), but it depends on jQuery, several icon fonts and remote fonts. Adapting it would mean a half-converted theme.

## 2. Portal UI before Phase 3A
- **Pipeline:** none. There is no `package.json`, Vite or node_modules. CSS is hand-written in `public/portal.css` (about 6 KB) and JavaScript in `public/registry.js`. The CSP is `default-src 'self'`, so no inline scripts or styles and no remote assets.
- **Admin layout:** `resources/views/layout.blade.php`, a top header with a horizontal nav from the `education/nav.blade.php` partial. It is extended by 46 views:
  - `access`, `account`, `dashboard`, `login`, `unit`
  - `cms/form`, `index`, `media`, `show`
  - `education/config`, `index`, `library`, `preview`, `profile`, `progress`, `scope`
  - `operations/*`: 29 pages, covering attendance, cards, CBT, curriculum, e-learning, e-library, hub, impersonation, inspections, intelligence, lessons, results, settings, store and verify
- **Admin partials:** `education/nav`, `education/fields`, `education/moves`, `cms/nav`, `cms/pager`, `list`, `operations/impersonate`, `operations/unit-picker` and `operations/card-svg`. PDF-only templates are `card-pdf`, `report-pdf`, `result-card-pdf` and `result-card`.
- **Public website, left alone:** `site/layout` and the `site/*` pages, `review/*` design concepts, the `errors/*` pages and the `site/` CSS. The public verification page `/verify/{handle}` uses the admin layout but must work for guests.
- **Shared markup classes:** `card`, `row`, `grid`, `stats`, `notice`, `line`, `pill`, `quiet`, `inline`, plain `table`, `details` and `summary`, `label input`, `meter`, `fieldset`.

## 3. Admin routes by module
| Module | Routes |
|---|---|
| Organisation | /dashboard, /units/{id}, POST /units, /access, /scope |
| Registry | /registry/{configuration, school, staff, learner}/{id?}, /sheets/{kind}, /imports/{id}, /movements/{id}, /registry-files/{id}, /images/{id} |
| Templates and notices | /library |
| Website CMS | /admin/website (index, create, edit, media, show, transitions) |
| Operations | /operations, /operations/settings |
| Cards | /cards, /cards/designs, /cards/print, /cards/mine, /cards/{id}/photo, public /verify/{handle} |
| Attendance | /attendance, /attendance/reports |
| Results and CBT | /results, /results/{schemes, card, mine, session, template}, /cbt, /cbt/take/{id}, /cbt/{id}/results |
| Curriculum | /curriculum, /lessons, /lessons/coverage, /lessons/files/{id} |
| Learning | /elibrary, /elibrary/{id}/{mode}, /elearning, /elearning/course/{id}, /elearning/course/{id}/progress |
| Store | /store, /store/report |
| Inspection | /inspections, /inspections/{id}, /inspections/{checklists, report, evidence/{id}} |
| Intelligence | /intelligence |
| Account and impersonation | /account, /account/password, /impersonation, /impersonation/stop |

## 4. Decision: build our own design system
**Path taken: a new design system.** I did not adapt the KEMIS theme, for three reasons:
1. Its licence for reuse cannot be confirmed.
2. It needs CDN fonts and toastr, jQuery and several icon fonts, which conflict with the CSP and the no-CDN rule.
3. Meeting the rail-and-drawer, token-based theming and WCAG requirements would mean rewriting it anyway.

Only layout ideas are taken from KEMIS (left sidebar, top bar, cards, tables); none of its markup or code.

**Implementation plan:**
- **CSS and assets:** one hand-written `public/admin.css` with design tokens for light and dark, and one small `public/admin.js` for presentation only. There is still no Node pipeline.
- **Font and icons:** vendored Inter (OFL-1.1) and a Lucide sprite (ISC), both under `public/vendor`.
- **Theme and colours:** the theme is stored per user server-side and rendered as `data-theme` on `<html>`, so there is no flash on load. Branding colours arrive through a same-origin `/brand.css`, as the CSP requires.
- **Components and pages:** anonymous Blade components live in `resources/views/components/`. `layout.blade.php` becomes the admin shell, so all 46 pages move at once. Their existing classes are restyled by the same component CSS that the Blade components emit.
- **Menu and branding:** the menu is defined in `config/menu.php`. Branding is stored as versioned `definitions` (family `branding`).
