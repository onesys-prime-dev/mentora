# Phase 9 home clean-up Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Needs you becomes the home's only "to act on" list; the duplicate cards go and the freed space gets My courses, My sections, Announcements and a Monitor summary; plus parent-page merge and four polish items.

**Architecture:** New items in `App\Services\Dashboard\NeedsYou` from one-query sources; card lists change in `DashboardController::WIDGETS` / `DashboardLayout::WIDGETS` (saved layouts drop unknown keys by themselves in `DashboardLayout::state`); new partials under `app/Views/pages/dashboard/partials/`.

**Tech Stack:** CodeIgniter 4.7, Shield, PHP 8, Tailwind v4 (`resources/css/app.css`), vanilla JS (`resources/js`), PHPUnit, Playwright.

**Spec:** `docs/feature-development/single-identity/home-cleanup-design.md` (H1–H14)

## Global Constraints

- No migrations, no data changes. Never touch mentora_db. Tests use mentora_test.
- Do not edit Messages code (`app/Services/Messaging`, `app/Controllers/Messaging`, `app/Filters/MessagesFilter.php`, `app/Views/pages/messages`, `resources/js/pages/messages`).
- Colours via tokens; `NoRawHexInComponentsTest`, `DarkHoverTextTest`, `NoActiveRoleOutsideCoreTest` stay green.
- PHPUnit per folder (memory); never two PHPUnit processes at once. Never `sed -i` on CRLF files.
- Commit per step (Tasks 1–2 = step 1, 3–5 = step 2, 6 = step 3, 7 = step 4); push at the end; no PR.
- Needs you item shape and wording follow `NeedsYou::item()` and `DeanAttentionRules::count()` ("1 section", "2 sections").

## Review Focus

1. A saved layout that hid/moved a removed card (`instructor:grading-queue`) must still render the home with no error and the new card shown → test in Task 2.
2. An instructor with 30 sections must not cost more Needs you queries than with one → the query test in Task 1 adds sections.
3. A dean or chair with nothing overdue/quiet gets no empty "0 …" items → Task 1 asserts absence.
4. Someone with no sections (new instructor) sees My sections' empty state, not an error → Task 4.
5. Monitor summary with no trend history (new term) shows figures without change arrows → Task 5.

---

### Task 1: Needs you gains grading, drafts, chair and dean oversight items

**Files:**
- Modify: `app/Services/Courses/UngradedWork.php`, `app/Models/Courses/OfferingDetail.php`, `app/Services/Courses/DeanDashboardService.php`, `app/Services/Dashboard/NeedsYou.php`, `app/Controllers/Dashboard/DashboardController.php`
- Test: `tests/database/Dashboard/NeedsYouTest.php`

**Interfaces:**
- Produces: `UngradedWork::byAssessment(list<int> $offeringIds): list<array{assessment_id:int, offering_id:int, title:string, waiting:int, oldest:string}>` (one query, same filters as `countByOffering`, archived assessments excluded, oldest first).
- Produces: `OfferingDetail::runningDepartments(list<int> $programIds): array<int, int>` offering id => department id, active sections, ids only (no `first_assignment` subquery).
- Produces: `DeanDashboardService::overview()` gains key `'facts'` (the array `facts()` returns). `NeedsYou::shared(User $user, ?array $deanFacts = null)` replaces `?int $deanAtRisk`; `DashboardController::$deanAtRisk` becomes `?array $deanFacts`.

- [ ] **Step 1: Failing tests** in `NeedsYouTest`:
  - `testInstructorGradingIsOneItemPerAssessment`: two ungraded submissions on "Midterm" in IT312 → item tier 1, role instructor, title `'Midterm: 2 to grade'`, meta contains `'IT312'` and `'oldest waiting'`, tool `grades`, count 2.
  - `testDraftsInARunningCourseAreOneHeadsUp`: a draft module in IT312 → one tier-3 instructor item `'1 item still unpublished'` (plural "items"), meta contains `IT312`, tool `courses`; none when nothing is draft.
  - `testChairSeesOverdueGradingAndQuietCourses`: Cara chairs NY; a submission handed in 30 days ago ungraded and a section with no activity → tier-3 chairperson items `'1 piece of work overdue for grading'` and `'1 quiet course'`; with neither, no such items.
  - `testDeanSeesBlockedSignoffOverdueFollowUpsAndDepartments`: tier-3 dean items for `signoff_blocked`, `followups_overdue`, overdue grading and quiet courses by department, titles as `DeanAttentionRules::items` makes them; absent when zero.
  - Extend `testQueriesStayFixedForFourRoles`: also add a second running offering with an assessment and ungraded submission before `$after`; `assertSame($before, $after)` still holds.
- [ ] **Step 2:** Run `vendor/bin/phpunit tests/database/Dashboard/NeedsYouTest.php` → new tests FAIL.
- [ ] **Step 3: Implement.** In `NeedsYou::all`: instructor (when `PageBlocks::allows($user,'grades','my-sections','instructor')`) adds grading items from `byAssessment` over `retrieveInstructorSections` ids, url = the Grades row link the grading-queue partial used (`grades` page for the offering/assessment); drafts via the three `retrieveDrafts` models grouped per offering, url = the course's Modules tab. Chair (inside `chairperson()`, after at-risk, under the same `monitor` permission) uses `UngradedWork::countByOffering($ids, overdueBefore)` + `CourseModuleModel::retrieveLastActivityByOffering` with `AcademicDefaults::thresholdsForUser`, links to the chair's Monitor url. Dean: `facts` from the passed-in array or `DeanDashboardService::facts($user, $rows, now)` with `$rows` built from `runningDepartments`; reuse `facts['at_risk']` for the existing at-risk item; map the four keys through `DeanAttentionRules::items($facts)` filtered to keys `signoff_blocked, followups_overdue, overdue_grading, inactive_courses` (tier 3, tool `monitor`, count = item count, url = item url).
- [ ] **Step 4:** Run the file → all PASS; run `tests/database/Dashboard` and `tests/feature/Home` → PASS.

### Task 2: remove the duplicate cards

**Files:**
- Modify: `DashboardController::WIDGETS`, `DashboardLayout::WIDGETS`, `DashboardController::dean()`
- Delete (only if `grep` finds no other user): `pages/dashboard/partials/{upcoming-tasks,grading-queue,at-risk-students,content-status}.php`, `chairperson/needs-attention.php`, `dean/needs-attention.php`, and their now-unused `DashboardService` methods / `resolveWidgetData` cases.
- Test: `tests/feature/Home/HomeTest.php`, `tests/feature/*DashboardTabsTest.php` (update the ones asserting removed cards)

- [ ] **Step 1: Failing tests** in `HomeTest`: `testDuplicateCardsAreGone` (student home lacks "Pending tasks"; instructor lacks "Grading queue", "Needs your attention", "Unpublished"; chair and dean lack "Needs attention" card heading); `testASavedLayoutWithRemovedCardsStillRenders` (insert `dashboard_layouts` row with order/hidden containing `instructor:grading-queue`, `student:upcoming-tasks` → 200, no error card).
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Interim lists (Tasks 3–5 finish them): student `key-metrics, my-courses, announcements, reminders`; instructor `teaching-load, class-progress`; chair `program-snapshot, instructor-workload, announcements, audit-highlights`; dean `college-snapshot, chairperson-activity, announcements`. Update tests that asserted removed cards: assert the same facts through Needs you instead, or delete the assertion where the card's behaviour no longer exists (note each in the commit body). Never skip a test.
- [ ] **Step 4:** Run `tests/feature` (per folder) and `tests/unit` → PASS.
- [ ] **Step 5: Commit** `feat(home): Needs you takes over the duplicate to-do cards`.

### Task 3: student My courses large card

**Files:** Modify `app/Views/pages/dashboard/partials/my-courses.php`, `DashboardController::WIDGETS['student']` order `my-courses, announcements, reminders, key-metrics` (same in `DashboardLayout`), `pages/home/partials/section.php` (a widget flag `'size' => 'tall'` → `lg:h-[34rem]` instead of `lg:h-80`); Read first: `pages/courses/partials/course-card.php` and the parent child page's Courses card (`pages/parent/dashboard.php`) for the compact variant. Test: `HomeTest::testStudentMyCoursesUsesCourseCards` (each enrolled offering renders `data-course-card`, link to the course; empty state when none).
- [ ] Failing test → implement (reuse course-card with a `compact` flag, grid `grid-cols-1 sm:grid-cols-2 3xl:grid-cols-3`) → pass → visual check at 390/1366/1920.

### Task 4: instructor My sections + Announcements

**Files:** Create `app/Views/pages/dashboard/partials/my-sections.php`; Modify `DashboardService` (`'my-sections' => getMySectionsData`: `getTeachingLoadData` rows + `completion:int|null` = average of that section's module completions from `getClassProgressData`), WIDGETS instructor `my-sections, announcements` (both files); delete `teaching-load.php`/`class-progress.php` partials if unused elsewhere. Test: `HomeTest::testInstructorMySections` (row shows `IT312`, `enrolled/capacity`, schedule, `role="progressbar"` with `aria-valuenow`; empty state "You're not teaching a section this term" when none) and announcements card present.
- [ ] Failing test → implement → pass.

### Task 5: Monitor summary for chair and dean

**Files:** Create `app/Services/Dashboard/MonitorSummary.php` with `MonitorSummary::for(User $user, string $role): ?array{totals: array, trends: ?array, footer: array, url: string}` scoped exactly as `MonitorController::college()`/`program()` (current term via `MonitorTrends::currentTermId`); move scope building into a shared private-free helper only if needed, else call `MonitorCollegeService::overview` + `MonitorTrends::cards` directly. Create `pages/dashboard/partials/monitor-summary.php` (four figures: Sections, Avg. progress, At risk, Inactive; change badge when trends exist; footer = departments/programs/instructors/students; link "Open Monitor"). WIDGETS: chair `monitor-summary, instructor-workload, announcements, audit-highlights`; dean `monitor-summary, chairperson-activity, announcements`; delete both snapshot partials if unused. Test: `tests/feature/Home/MonitorSummaryTest.php`: figures equal the Monitor page's totals for the same fixture; no change badge without history; blocked (no college/program) shows the existing blocked notice.
- [ ] Failing test → implement → pass → Commit `feat(home): My courses, My sections and the Monitor summary`.

### Task 6: parent child page

**Files:** Modify `app/Views/pages/parent/dashboard.php`, `pages/parent/partials/attention.php` (gains a "Due soon" group from `deadlines`), delete `partials/deadlines.php` if unused; phone tabs Attention, Courses; Courses `lg:col-span-6` → `lg:col-span-9` minus the attention column (attention keeps `lg:col-span-3`, one card full height). Test: the existing parent dashboard feature test — deadlines text appears inside `data-phone-panel="attention"`; no `deadlines` tab.
- [ ] Failing test → implement → pass → Commit `feat(parent): deadlines fold into Needs attention`.

### Task 7: polish

**Files:** chair/dean partials (`border-[#F6F7FA]`, `border-[#F1F3F8]`, `hover:bg-[#F8FAFF]` → `border-black/5`, `hover:bg-white/40`); `layouts/partials/header.php` (dot on `#app-menu-button` when any `$launcherGroups` tile has `badge > 0`, aria-label "Apps, something needs you"); `resources/css/app.css` + `resources/js/shared/scroll-fade.js` (sets `data-fade-top`/`data-fade-bottom` on `.scroll-area` from scroll position, on load/scroll/resize; CSS `mask-image` linear gradients, 24px); `pages/home/partials/identity.php` role chips: per-role tokens `--role-<role>-bg/fg` (light+dark) and an icon (`icon()` names existing in the sprite).
Tests: `tests/unit/DashboardSeparatorsTest.php` (no `#F6F7FA|#F1F3F8|#F8FAFF` under `pages/dashboard/partials`); `LauncherTest::testAppsButtonDotWhenATileHasABadge` and no dot when none; `HomeTest` role chips carry `data-home-role` and distinct class per role.
- [ ] Failing tests → implement → `npm run build` → pass → Commit `fix(ui): separators, launcher dot, scroll fades, role chips`.

### Task 8: verification and docs

- [ ] PHPUnit per folder (unit, database, feature); `npm run build`; e2e `npx playwright test --project=chromium` in batches (responsive via shards); update e2e specs that named removed cards.
- [ ] Visual check phone/1366/1920, light and dark, each role.
- [ ] `requirements.md` and `open-questions.md`: dated H1–H14 entries (keep CRLF); `test-strategy.md` results row.
- [ ] Commit `docs: Phase 9 home clean-up results`; push the branch; no PR.
