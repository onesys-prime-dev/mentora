# Phase 10 home polish Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The five Phase 10 home changes: My sections as course cards, overdue grading findable on Monitor, clickable card headers, Needs you design A, and a profile card that opens the account menu.

**Architecture:** Reuse what exists: `courses/partials/course-card.php` for sections, `MonitorCollegeService::metrics()` for a new per-group figure (UngradedWork, as Needs you counts it), one header component for the standard cards, and `resources/js/shared/profile-menu.js`, which already opens the menu for any `[data-profile-menu-trigger]`.

**Tech Stack:** CodeIgniter 4.7 + Shield, PHP 8, Tailwind v4 tokens (resources/css/app.css), PHPUnit, Playwright.

**Spec:** `docs/feature-development/single-identity/home-polish-design.md`

## Global Constraints

- Branch `feat/single-identity-p10-home-polish` from `feat/single-identity-p9-home-cleanup`; commit per task, push at the end, no PR.
- No schema change, no data change, never touch mentora_db, no Messages code.
- Colours only from tokens (`danger`, `warn`, `neutral`, `brand` and their `-tint`), so dark mode follows; colour never the only cue.
- Phone width: 16px gutters, no horizontal page scroll (the Monitor table scrolls inside its own region as today).
- PHPUnit per folder (unit, database, feature), never two at once; `npm run build` after CSS/JS changes; e2e `--project=chromium`.
- Keep existing data attributes tests rely on: `data-needs-item`, `data-needs-tier`, `data-needs-all`, `data-needs-empty`, `data-card-title`, `data-section-row`, `data-home-profile`.

## Review Focus

1. A Needs you count and the Monitor column disagree (different threshold or started-term rule): the top rows sorted by Overdue grading must add up to the item's count (Task 2 test).
2. Clicking a header inside Edit dashboard navigates: cards there sit in an `inert` wrapper (edit-cell.php), so a header link must stay inert (Task 5 test: edit mode has no focusable header link).
3. A section with capacity 0 reads "full" or "0 / 0": must read "N students" in neutral (Task 4 test).
4. The profile card's click both opens the menu and the document "click outside" handler closes it again: card must be a registered trigger (Task 6 e2e).
5. The due pill at midnight edges: an item due in 23 hours on the next calendar day reads "Tomorrow …" amber, one past due reads red "Overdue · …" (Task 3 test with fixed times).

---

### Task 1: Overdue grading on Monitor

**Files:**
- Modify: `app/Services/Courses/MonitorCollegeService.php` (`overview()` facts, `metrics()`)
- Modify: `app/Services/Courses/MonitorCollegeFilters.php:22` (SORTABLE)
- Modify: `app/Views/pages/monitor/index.php` ($columns, cell rendering)
- Modify: `app/Services/Courses/CollegeReportService.php` (monitorLines header and row), `app/Views/pages/dean/report-print.php`
- Test: `tests/database/MonitorCollegeServiceTest.php`, `tests/feature/MonitorCollegePageTest.php`, `tests/feature/CollegeReportPageTest.php`

**Interfaces:**
- Produces: each `overview()['groups'][*]` and `['totals']` carries `'overdue_grading' => int`; `MonitorCollegeFilters::SORTABLE` includes `'overdue_grading'`; table column key `overdue_grading`, header "Overdue grading".

- [ ] **Step 1: Failing tests**
  - `testOverdueGradingCountsWorkWaitingPastTheThreshold`: one section with a submission handed in `overdueGradingDays + 1` days ago (ungraded, student enrolled) and one handed in 1 day ago; `groups` (compare=course) row for it has `overdue_grading === 1`; `totals['overdue_grading'] === 1`.
  - `testSortingByOverdueGradingPutsTheMostFirst`: two sections with 2 and 1 overdue; `sort=overdue_grading&dir=desc` returns the 2 first.
  - Feature: the Monitor page (chair, program tab) shows a column header "Overdue grading" and the count in the row; CSV header contains "Overdue grading".
- [ ] **Step 2: Run, expect FAIL** — `php vendor/bin/phpunit tests/database/MonitorCollegeServiceTest.php --filter OverdueGrading` (undefined index).
- [ ] **Step 3: Implement.** In `overview()` add `$facts['overdue']`: group `$offeringIds` by `thresholdsForOfferings()[id]['overdueGradingDays']`, call `UngradedWork::countByOffering($ids, date('Y-m-d H:i:s', strtotime("-{$days} days")))` per group, merge. Only sections whose term has begun (`OfferingDetail::started`), as NeedsYou. In `metrics()` sum `$facts['overdue'][$id] ?? 0` into `'overdue_grading'` (placed after `turnaround`). Column after "Grading turnaround"; cell shows the number, warn colour when > 0. CSV column "Overdue grading" after "Grading turnaround (hours)"; print view one more cell in the same place.
- [ ] **Step 4: Run, expect PASS**; then the whole `tests/database/MonitorCollegeServiceTest.php`, `MonitorManyProgramsTest.php`, and feature Monitor/CollegeReport tests (update header assertions that list columns).
- [ ] **Step 5: Commit** `feat(monitor): overdue grading per section, program and department`

### Task 2: Needs you oversight items open Monitor sorted

**Files:**
- Modify: `app/Services/Dashboard/NeedsYou.php` (chairperson overdue + quiet urls ~L310-330; dean rewrite ~L285-295)
- Modify: `app/Services/Courses/DeanAttentionRules.php:62,66`
- Test: `tests/database/Dashboard/NeedsYouTest.php`

**Interfaces:**
- Consumes: Task 1 sort key `overdue_grading`; existing sort key `inactive`.
- Produces: urls
  - chair overdue: `PageBlocks::urlFor('monitor','chairperson') . '?' . http_build_query(['tab' => 'program', 'compare' => 'course', 'sort' => 'overdue_grading', 'dir' => 'desc'])`
  - chair quiet: same with `'sort' => 'inactive'`
  - dean per department: `site_url('monitor') . '?' . http_build_query(['tab' => 'college', 'department' => $id, 'compare' => 'course', 'sort' => 'overdue_grading'|'inactive', 'dir' => 'desc'])`

- [ ] **Step 1: Failing tests** — update the existing chair/dean url assertions to the urls above (the dean quiet test added in 5073714f gains `compare`, `sort`, `dir`), and add `testOverdueGradingItemMatchesTheMonitorColumn`: for the chair fixture, the item's `count` equals `array_sum(array_column(MonitorCollegeService(programs: …)->overview(chair, MonitorCollegeFilters::fromInput(['compare'=>'course','sort'=>'overdue_grading','dir'=>'desc']))['groups'], 'overdue_grading'))`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement** the urls (the dean's `inactive_courses` rewrite in NeedsYou goes away: DeanAttentionRules builds the Monitor url itself).
- [ ] **Step 4: Run NeedsYouTest, DeanAttentionRules tests, DeanDashboardPageTest; expect PASS.**
- [ ] **Step 5: Commit** `fix(home): overdue grading and quiet courses open Monitor sorted by them`

### Task 3: Needs you, design A

**Files:**
- Modify: `app/Views/pages/home/partials/needs-you.php`
- Test: `tests/feature/Home/HomeTest.php` (or the existing Needs you feature test), `tests/unit/` none

**Interfaces:**
- Produces: tier header `li[data-needs-tier=N]` containing the tier name and `[data-needs-tier-count]` (items of that tier on this card); item `a[data-needs-item]` gains `data-needs-urgency="overdue|soon|later"` when it has a due date; due pill `[data-needs-due]`; waiting pill `[data-needs-waiting]` for tier 1 items with `since`.

- [ ] **Step 1: Failing tests** in a new `tests/feature/Home/NeedsYouCardTest.php` rendering `view('pages/home/partials/needs-you', ['needs' => […], 'full' => false, 'chips' => false])` with hand-built items (shape from `NeedsYou::item`):
  - tier counts: two tier-1 and one tier-3 items → `[data-needs-tier="1"] [data-needs-tier-count]` reads "2", tier 3 reads "1".
  - urgency: due `-1 day` → `data-needs-urgency="overdue"` and pill text starts "Overdue · "; due `+3 hours` → `soon`, text starts "Today " or "Tomorrow "; due `+4 days` → `later`.
  - waiting: tier-1 item with `since` 3 days ago → `[data-needs-waiting]` reads "Waiting 3 days".
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement** per spec §4: tier header (icon in `bg-<tone>-tint` circle, name `text-<tone>`, count pill), tones 1 `danger` / 2 `warn` / 3 `neutral`; items `border-l-4 border-l-<tone>`; tier-3 items `p-2.5 shadow-none` with `font-semibold` title. Due label: past → "Overdue · M j"; within 24h → "Today g:i A" / "Tomorrow g:i A"; within 6 days → "D g:i A"; else "M j". Icons from the existing set (`attention`, `time-mono`, and the notifications bell icon) — check `icon()` names before use.
- [ ] **Step 4: Run the new test, HomeTest, the /needs-you page tests; expect PASS. `npm run build`.**
- [ ] **Step 5: Commit** `feat(home): Needs you groups and urgency stand out (design A)`

### Task 4: My sections as course cards

**Files:**
- Modify: `app/Views/pages/courses/partials/course-card.php` (new optional `roster` param)
- Modify: `app/Views/pages/dashboard/partials/my-sections.php`
- Test: `tests/feature/Home/HomeTest.php`, `tests/feature/CourseGridContainerTest.php` (must still pass unchanged)

**Interfaces:**
- Produces: `course-card` param `roster` (bool, default false): when true, renders `[data-course-roster]` "E / C students" (`text-warn` when C > 0 and E ≥ C) or "E student(s)" when C is 0.

- [ ] **Step 1: Failing tests** — HomeTest: instructor home has `[data-section-row]` elements that are course cards (contain `img` and `[role=progressbar]` labelled "Class progress"), roster "1 / 40 students"; a capacity-0 section reads "1 student" (singular; "2 students" plural) in the neutral colour, never warn. Existing My sections progress tests keep their `aria-valuenow` checks (the progressbar is the card's).
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement** — my-sections.php: the My courses grid markup (H3) with `<li data-section-row>` around `view('pages/courses/partials/course-card', ['course' => $section + ['progress' => $section['completion'] ?? 0], 'userRole' => $userRole, 'isInstructor' => true, 'compact' => true, 'roster' => true])`. Keep header and empty state.
- [ ] **Step 4: Run HomeTest, CourseGridContainerTest, DashboardServiceTest; expect PASS.**
- [ ] **Step 5: Commit** `feat(home): My sections uses the course card`

### Task 5: Card headers are links

**Files:**
- Create: `app/Views/components/card-header.php`
- Modify: every home card header: `pages/home/partials/needs-you.php`, `pages/home/partials/children.php`, `pages/home/partials/institution.php` (Recent activity), `pages/dashboard/partials/{my-courses,my-sections,announcements,reminders,monitor-summary,inactive-courses}.php`, `chairperson/{announcements,audit-highlights,instructor-workload}.php`, `dean/{announcements,chairperson-activity}.php`
- Test: `tests/feature/Home/CardHeaderTest.php`

**Interfaces:**
- Produces: `view('components/card-header', ['title' => string, 'href' => ?string, 'action' => ?string, 'id' => ?string, 'tag' => 'h2'|'span'])`. With `href`: one `<a data-card-header href>` wrapping the title (`data-card-title` kept on the title) and, when `action` is set, `action` text plus a chevron (no inner link). Without `href`: the plain bar as today. Classes: the existing bar (`shrink-0 flex items-center justify-between px-4 sm:px-6 py-3 bg-black/10`) plus `transition hover:bg-black/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand/50`.
- Dean and workload cards whose header is a different style keep their look: wrap their title row in the same `<a data-card-header>` with their own classes.

- [ ] **Step 1: Failing test** — for each role's home (student, instructor, chairperson, dean, parent), every `[data-card-title]` that has a page sits inside `a[data-card-header]` whose href is the card's page: Needs you → `/needs-you`; My courses / My sections → courses page; Announcements → `/announcements`; Reminders → `/calendar`; Monitor → Monitor url; Instructor workload → `/teaching-load`; Chairperson activity → `/dean/chairperson-review`; College announcements → `/announcements?level=posted`. No card has two links with the same href in its header. In `?edit=1` there is no `a[data-card-header]` outside an `[inert]` ancestor.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement** the component and swap each header; delete the old inner "View all"/"See all" `<a>` (its text moves into `action`).
- [ ] **Step 4: Run CardHeaderTest, HomeTest, all dashboard tab/page tests; expect PASS. `npm run build`.**
- [ ] **Step 5: Commit** `feat(home): card headers link to their page`

### Task 6: Profile card opens the account menu

**Files:**
- Modify: `app/Views/pages/home/partials/identity.php`
- Modify: `resources/js/shared/profile-menu.js` only if the arrow/anchor logic needs the card (it reads `trigger.id`)
- Test: `tests/feature/Home/HomeTest.php`, `tests/e2e/profile-card.spec.js` (or a new home spec case)

**Interfaces:**
- Consumes: `[data-profile-menu-trigger]`, `#profile-menu-panel` (header.php).

- [ ] **Step 1: Failing tests** — HomeTest: `[data-home-profile]` is a `button[type=button]` with `data-profile-menu-trigger`, `aria-controls="profile-menu-panel"`, `aria-expanded="false"`, `aria-haspopup="menu"`, and an accessible name "Account menu" (+ ", profile incomplete" when the header's dot shows). e2e: clicking the home profile card shows `#profile-menu-panel`; Escape closes it and focus returns to the card; at 375px the same panel opens.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement** — wrapper `div` → `button` with the header button's hover classes (`transition duration-150 hover:-translate-y-0.5 hover:border-brand/50 hover:bg-white hover:shadow-md active:translate-y-0 active:scale-95 motion-reduce:…` and the focus ring), `text-left w-full`; the roles `ul` becomes a `span` list (no list inside a button) keeping `data-home-roles` / `data-home-role`.
- [ ] **Step 4: Run tests; `npm run build`; expect PASS.**
- [ ] **Step 5: Commit** `feat(home): the profile card opens the account menu`

### Task 7: Browser run, visual check, records

**Files:**
- Modify: `tests/e2e/responsive.spec.js`, `dean.spec.js`, `chairperson.spec.js` where they click the removed inner links or count links
- Modify: `docs/feature-development/single-identity/open-questions.md` (Phase 10 decisions: the four calls listed when the design was approved), `test-strategy.md` (Phase 10 row)

- [ ] **Step 1:** Full PHPUnit: unit, database, feature (feature in the background). Expected: all OK.
- [ ] **Step 2:** e2e: home and monitor files, then responsive shards 1-11 and dean/chairperson. Expected: all pass, axe clean.
- [ ] **Step 3:** Visual check at 1366 and 375, light and dark, for each role's home and the Monitor table; fix what reads wrong.
- [ ] **Step 4:** Records; commit `test: Phase 10 browser run and decision record`; push the branch.
