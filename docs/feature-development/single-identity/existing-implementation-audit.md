# Existing implementation audit

Read-only pass, 2026-11-23, on `feat/messages-open-p1-parties` @ 5435f18a. Keep/replace/retire marks are **recommendations only** until Stage 3; final marks go in the plan.

Totals without `docs/`: **84 files, 227 occurrences** of `active_role|ActiveRoleService|activeRole|preferredRole(|usableGroups(|switchRole|role-switch`: app 53/121, resources/js 2/9, tests 29/97. Messages accounts for ~13 app files; Messages Phase 1 removes them (Messages D20).

## Core mechanism
| Item | What it does | Note |
|---|---|---|
| `app/Services/Auth/ActiveRoleService.php` | `resolve()`: session `active_role` → saved `user_profiles.active_role` → `preferredRole()` (dean, chair, first non-parent, first). Writes the result back to session **and DB on every call**, including view renders and impersonated GETs. `usableGroups()` drops `dean` when the dean has no assignment and holds another role. | `preferredRole` order differs from UP D12 (no instructor-before-admin, no student-before-parent rule) |
| `app/Services/Auth/RoleAuthorization.php` | Route gate: `resolve() === role && inGroup(role)` | **The big one**: every `role:x` route group requires x to be the active role |
| `app/Filters/RoleFilter.php` | `role:` alias, delegates to RoleAuthorization | |
| `app/Helpers/active_role_helper.php`, `Config/Autoload.php:91` | `active_role()` helper | |
| `user_profiles.active_role` (migration 2026-10-09-000002), `UserProfileModel` allowed field + rule | saved choice | data; dropping the column needs approval |
| Session key `active_role`; `impersonation.previous_role` | | |
| `Routes.php:7` `POST role/switch` → `RedirectController::switchRole` | switch endpoint | |
| `RedirectController::index` | `/` → dashboard map by active role (includes a dead `registrar` entry) | |

## Switcher UI
- `layouts/partials/header.php:346-373`: in the account dropdown, shown when the user holds >1 group; lists raw Shield groups.
- `resources/js/shared/role-switch.js` (+ `app.js:13` import): POSTs, clears storage/caches, navigates.
- Tests: `tests/js/shared/role-switch.test.js`, `RoleSwitchTest`, e2e `chairperson.spec.js`, `dean.spec.js` click it.

## Other active-role reads (outside Messages)
- **Navigation:** `header.php` `$userRole` drives the Apps tiles (`navigation_helper.php global_apps($role)`, `role_home`), My Profile link, student meta. `layouts/app.php:25` shows the institution side menu for `institutional_admin`.
- **Dashboards:** `pages/dashboard/index.php:39` and 11 partials (`$userRole = active_role() ?: groups[0]`). `DashboardService::getDashboardWidgets` already merges widgets for **every** group held; only the views branch on the active role.
- **Courses:** CourseController:96 (URL prefix), CourseService:91 (list), CourseMembership:33 (`canAccess`), CourseViewer:98 (dean read-only view), CourseAbilities:37, GradeService:93, FollowUpService:36 (sender dean/chair), ChairpersonReviewService:93, CollegeAnnouncementService:574. `CourseMembership::roleIn()` already decides per course (instructor > chair > student) without the active role.
- **Grades:** GradeOverrideRequestService (825, 950, 986: decider, requester role, chair endorse), GradeSignoffService (158, 169, 397, 526: dean vs inst. admin signer and label).
- **Calendar/schedule:** CalendarEventService:160, ScheduleService:55, `pages/calendar/index.php:22`.
- **Audit:** AuditLogger:109 stores the actor's active role on every entry.
- **Impersonation:** `Services/Admin/Impersonation.php` saves/sets/restores the session role; target role = saved profile role else `preferredRole` over raw groups. ImpersonationFilter blocks non-GET. Entry: system admin and `institution/view-as/(id)`.
- **Messages (owned by Messages track):** MessagesFilter:34, MessagesPageController, ReportController, ReportsPageController, MessagingContextResolver and 9 messaging services.
- **Read-only institutions:** ReadOnlyFilter never reads the active role.

## Facts that bound the design
- One institution per account (unique `institution_users.user_id`); system admins belong to none.
- Roles held = Shield groups (`auth_groups_users`). Assignment tables give scope: `instructor_assignments`, `chairperson_assignments` (one chair per department), `dean_assignments`, `parent_student_links`.
- Chair and dean are mutually exclusive (ChairAssignmentService:121, DeanAssignmentService:57).
- `RolePermissions::allows($user, $perm, ?$asRole)` and PermissionFilter `perm@role` already accept an explicit role.
- System admin uses its own layout and `group:admin`, not `role:`.

## Chair, dean and parent screens
**Chairperson** (`role:chairperson, readonly`): shared dashboard (`pages/dashboard/index` + `chairperson/*` partials), announcements, follow-ups, override-requests, calendar, schedule, courses (`pages/courses/chairperson-index`), grades, monitor-program, course view + instructor API set.
**Dean** (`role:dean, readonly`): `pages/dean/dashboard` (or `no-assignment`), courses, grades, approvals, signoff, follow-ups, announcements, reports export/print, teaching-load (+instructor), chairperson-review, monitor-college (+programs), course view read-only.
**Parent** (`role:parent, readonly, permission:children.view`): `pages/parent/dashboard` (or `portal-off`/`not-linked`), children/(id), profile, calendar, grades, child course pages and APIs.
Shared by all: messages, messages/(id), messages/reports.

## Tests that set the active role
~29 files (unit, database, feature, e2e, JS). Most set session `active_role` or `user_profiles.active_role` to pick a role; they will need rewriting rather than deleting.

## Not yet checked
Admin/Institution ViewAs controllers line by line; visual review of each chair/dean/parent screen (Stage 2).

## Design-language survey (Stage 2, 2026-11-24)
**Reference language:** `layouts/app` (wallpaper body, sticky white header, Apps launcher of `app-tile`s, account menu), components (`page-head`, `back-link`, `toolbar`, `data-table`, `empty-state`, `metric-card`, `status-badge`, `tabs`, `dialog`, `confirm`, `skeleton`, `pagination`, ...; `app-menu.php` and `filter-dropdown.php` are empty files; **no button and no error-state component**). Tokens: brand `#0040A6`, brand-dark, brand-tint, accent; no status, radius or shadow tokens (raw hex in markup, each needing a dark-mode remap in `app.css`).
**Student/instructor dashboard:** term heading + search, 12-col grid of **glass widget cards** (`bg-white/20 backdrop-blur-xl border-white/30 shadow-xl rounded-3xl`, `bg-black/10` header band, `font-display` title), phone tabs below `lg`, inline empty text, no loading or error state.
**Management pages:** white panel + `back-link` + `page-head` + `toolbar`/`data-table` (newer) or `components/back` + hand-written `<h1>` (older).

**Per screen (gap summary):**
- Chair dashboard partials: flat white cards, 10-14 raw hex per file, bespoke rail layout, no shared components. `chairperson/profile-card.php` says the flat look is **deliberately different** from the glass look (from #179 "redesign the chairperson dashboard", 2026-10-14; dean dashboard #236 followed it).
- Dean dashboard partials: flat but `shadow-sm` without ring, so differs from chair too. Dean dashboard: sr-only `<h1>`, no term heading, no search.
- Dean pages courses, approvals, signoff, announcements, teaching-load, chairperson-review, monitor-college: follow the management pattern (some white-on-white sections; hand-written table in monitor-college Compare; teaching-load-instructor has no error branch).
- `courses/chairperson-index.php`, `courses/monitor-program.php`: older head, hand-built filters/pagination, bespoke tiles and tables (monitor-program furthest from its twin monitor-college).
- `chairperson/override-requests.php`: pattern OK, no error branch.
- `follow-ups`, `announcements`: match.
- `grades/index.php` chair/dean branch: hand-built pill tabs, raw selects, bespoke program table.
- `calendar`: older back link, hand-written nav buttons. `schedule`: no `<h1>`, no panel, no error state, inline grid, no phone layout.
- Parent dashboard: `page-head` "Parent", white sections straight on wallpaper, no grid, no term heading, no error state; its own `course-card` differs from `courses/partials/course-card`. Parent course tabs: fine. Profile: hand-written button. portal-off / not-linked: `page-head` + `empty-state` on wallpaper.
- Institution home: component-driven.
- Repeated: load-error box copy-pasted in ~14 views; primary button class hand-written in ~10 views at three sizes.

**Top 5 gaps:** (1) three dashboard card styles (glass vs chair flat vs dean flat; parent loose sections); (2) different dashboard frames; (3) chair pages on the older head and hand-built controls; (4) inconsistent/duplicated empty, error, loading states; (5) raw hex and hand-written buttons instead of tokens/components.

## Final marks (Stage 3)
The per-read table with reuse/refactor/replace/retire marks is `read-inventory.md` §1 (43 rows: 22 refactor, 13 retire, 6 replace, 2 reuse) and §2 (29 test files with their rewrite). Screen marks are D31. `implementation-plan.md` "Inventory and marks" maps every row to its task.
