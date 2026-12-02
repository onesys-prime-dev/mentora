# UI/UX design

Draft for approval, Stage 2, 2026-11-24. Mockups in `mockups/` (open the HTML files; they reference `light.png` and `cover1.jpg` beside them, served by the visual companion as `/files/`). Reference language: `layouts/app`, `components/*`, `resources/css/app.css`; design survey in `existing-implementation-audit.md`.

## Picks
| # | Screen | Mockup | Pick | Decision |
|---|---|---|---|---|
| 1 | Dashboard card style | `card-style.html` | A glass for every role | D21 |
| 2 | Home | `home.html` | A identity rail, tall "Needs you", role sections | D22 |
| 3 | Launcher + account menu | `launcher.html` | B Everyday + Your tools with counts; menu red dot only | D23, D24 |
| 4 | Courses | `courses-v2.html` | A tabs, only with 2+ blocks, own first | D25 |
| 5 | Tab style | `tab-style.html`, `tab-style-v2.html` | B underline (`components/tabs`) | D26 |
| 6 | Approvals | `approvals.html` | C table + dialog with flag banner | D27 |
| 7 | Calendar | `calendar.html` | A toggle chips | D28 |
| 8 | Monitor | `monitor.html` | C merged page + trends | D29 |
| 9 | Child page | `child.html` | A glass dashboard | D30 |
| — | All other screens | text verdict table | approved | D31 |

## Shared rules
- **Cards:** dashboard widgets use the existing glass card exactly (`bg-white/20 backdrop-blur-xl border-white/30 shadow-xl rounded-3xl`, `bg-black/10` header band, `font-display` title, "See all" link). Management pages keep the white panel + `back-link` + `page-head` + `toolbar`/`data-table` pattern (the newer head; the older `components/back` + hand-written `<h1>` is retired on these screens).
- **Course card:** `courses/partials/course-card.php` everywhere a course is listed (Courses tabs, child dashboard). Oversight cards add instructor/chair lines; the child version shows standing ("So far 72%" + tag) instead of class progress. The parent's own `course-card` partial is retired.
- **Role chip:** small brand-tint pill ("Dean", "Instructor", "Parent: Ana"), same in "Needs you", notifications, calendar legend.
- **Tabs:** `components/tabs`, only with 2+ blocks; pickers in a row beneath; lists as light pills (D26).
- **Flags:** status badges "You raised this" (self-review) and "Instructor's child"; dialogs carry an explanatory banner and name the action (D27).
- **States:** every screen: loading (`skeleton`), empty (`empty-state` with a next action), error (new `error-state` component: what failed + "Try again"), blocked (explanatory `empty-state` naming who can fix it).
- **New shared pieces:** `components/error-state`, `components/button` (primary, outline, sizes sm/md), status colour tokens (warn, danger, success, neutral) with dark-mode values in `app.css`.
- **Phones:** home phone tabs "Needs you" + one per role; launcher grid unchanged; tabs scroll horizontally; chips wrap; tables use `data-table` phone rows.

## Home (D22)
Top row: term heading (`text-fluid-h1 font-display`), "Edit dashboard", search. Left rail (3 cols): profile card listing every role highest first, then the top role's section. Centre: "Needs you" (tall, top 7, "See all (n)", tiers as quiet sub-labels). Right: other role sections, highest first, stacking and scrolling inside for 3+ roles. Edit mode adds Hide/Show and Move up/Move down buttons on each widget except "Needs you".

## Launcher and account menu (D23, D24)
Apps panel: "Everyday" grid, then "Your tools" grid with red count badges on tools waiting on you. Account menu: avatar, name, roles under it, My profile (red dot when D15 applies), Account settings, Help (disabled, "Coming soon"), Sign out. No switcher.

## Combined pages
- **Courses (D25):** tabs Teaching/Enrolled first, then My department, My college, Institution as held; oversight tabs have search, program filter, at-risk filter, pagination.
- **Grades (D26):** tabs My grades / My sections / Program / College / one per child as held; pickers row; list pills.
- **Approvals (D27), Sign-off:** tabs per deciding role; `data-table`; review dialog with banner for flagged items.
- **Calendar, Schedule (D28):** chips per role colour above the calendar/timetable; Schedule gains `<h1>`, panel, phone layout, error state.
- **Monitor (D29):** page-head, program/term pickers, four metric-cards with week-over-week change and trend line, Compare bar chart (table toggle), At-risk students `data-table`, Recent activity; "No trend yet" in the first week.
- **Announcements, Follow-ups, Teaching load, Chairperson review, Reports:** management-page pattern, verdicts in D31.

## Child page (D30)
Top row: "Ana · 1st term 2026-27", "View calendar". Grid: child card (avatar, programme, average), Courses (course cards with standing), Needs attention, Deadlines; past terms at the bottom of Courses.
