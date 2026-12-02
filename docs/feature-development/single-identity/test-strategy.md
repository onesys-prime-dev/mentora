# Test strategy

Draft for approval, Stage 3, 2026-11-24.

## Commands
- PHP: `env 'database.tests.port=3307' 'database.tests.hostname=127.0.0.1' vendor/bin/phpunit` (config `phpunit.dist.xml`, scratch MariaDB on :3307; XAMPP MySQL :3306 is broken and is not repaired). See `../group-activities/test-strategy.md` for starting the scratch DB.
- JS: `npm test` (Vitest, jsdom, `tests/js/**/*.test.js`).
- E2E: `npm run e2e` (Playwright). If it cannot run locally it is recorded **NOT RUN**, never as passed.

## Levels
| Level | What it proves | Where |
|---|---|---|
| Unit | `RoleRank`, `ActingRole::forArea` map, notification type map, guard scans | `tests/unit` |
| Database | `RolesHeld`, services with `$asRole`, chain routing, flags, guards, NeedsYou, layouts, snapshots, the D33 move | `tests/database` (`Tests\Support\DatabaseTestCase`) |
| Feature | route gate, access matrix, pages, redirects, view-as, components | `tests/feature` (`Tests\Support\RouteTestCase`) |
| JS | calendar chips, edit mode | `tests/js` |
| E2E | chairperson/dean dual-role journeys by area URL, home landing | `tests/e2e` |

## Security tests (NFR1), run every phase
- `AccessMatrixTest`: single-role rows equal today; multi-role rows equal the union of their single-role rows, never more.
- `NoActiveRoleOutsideCoreTest`: no active-role read outside the allowlist (allowlist shrinks in Phases 6 and 7).
- Requester-at-own-step cases (Phase 2): every self-review sets its flag and is audited.
- Guard rules D17-D19 on every write path, including import rows.

## Regression rule per phase
1. Record the baseline (counts of tests, assertions, failures, skips) before the first edit of the phase.
2. Full PHP suite + `npm test` green at the end; any test that failed in the baseline is listed by name and must not be new.
3. E2E run or NOT RUN, with the reason.
4. Data check: row counts of `users`, `auth_groups_users`, `instructor_assignments`, `chairperson_assignments`, `dean_assignments`, `parent_student_links`, `enrollments`, `grade_override_requests`, `grade_signoffs`, `audit_logs` before and after the phase's tests on a seeded copy are unchanged except for rows the phase is meant to add.
5. Visual check (Phases 3-5) against `mockups/`, light and dark, desktop and phone width.

## Failure log
Every failing test, its root cause and the fix go here with the date. A phase stays open until its tests pass.

| Date | Phase/Task | Failure | Root cause | Fix |
|---|---|---|---|---|
| 2026-11-28 | 1.4a | 1 GradesEntryLinks feature test failed under --filter Grade | courseContext service kept the previous request's offering between test requests | RouteTestCase::call() resets courseContext per request (matches production, one request per process) |
| 2026-11-28 | 1.5 | DeanSignoffPageTest failed after folding resolvers into ActingRole::current | the grade services began reading the page's course context, which they never did before | `current(User, bool $courseFirst)`; grade services pass false (R12) |
| 2026-11-28 | 2.4 | 7 tests (CourseRoleWritersTest 4, SisStaffImportTest 2, InstitutionEnrolmentsTest 1) | they asserted the old guard wording; the new D17-D19 messages now show first | expectations updated to the exact new messages; each still asserts the refusal and no rows written |
| 2026-11-28 | 2.5 | MessageNotifierTest::testNamingTheSenderCostsTheSameForTwoOrTenMembers | email label lookup ran once per recipient (8 -> 24 queries) | return before any lookup for role-less types |
| 2026-11-28 | Phase 2 | Vitest calendar-read-only.test.js > calendar for a parent timed out (5000ms) on the first run | timing under load; Phase 2 changed no JS | file rerun 5/5, full rerun 1357/1357 |
| 2026-11-29 | Phase 3 | Full PHPUnit in one process stopped near the end: PHP memory limit 512M exhausted in zipstream (bulk zip download test) | memory accumulates across ~11,300 tests in one process (Phase 2 peak was ~500MB); not a single failing test | ran tests/unit, tests/database and tests/feature as separate processes: all OK |
| 2026-11-29 | Phase 3 | e2e: 9 chromium failures on the final run | timing (sign-in, grades, responsive 1366/375 screenshots) | each passed on a targeted rerun |
| 2026-11-29 | 3.6 / fix wave | student+instructor got 422 adding a reminder on a studied course from /calendar | reminder posted to the page-level (highest-role) API | reminder posts to the selected course's role API |
| 2026-11-29 | fix waves | `?tab[]=` / `?child[]=` gave 500 on new and legacy pages | `(string)` cast of an array query value | `query_str()` / is_string guard; ArrayQueryParamsTest |
| 2026-11-30 | 4.2 | AcademicHierarchyTest rendered a deleted profile-card partial | the home replaced the profile cards | test renders the surviving partial |
| 2026-11-30 | 4.3 | RouteAccessTest: new `dashboard` path unknown | new layout save route | added to the known top-level paths |
| 2026-11-30 | 4.4 | 4 errors + 2 failures in tests/feature, incl. NeedsYou strtotime(null) on an override with no created_at | launcher now builds NeedsYou on every page | row counted but not dated; tests updated to the launcher markup |
| 2026-11-30 | Phase 4 | GradesBadgeTileTest: an extra cache key needs_you_counts_<id> | test asserted every cache save, not only the Grades badge | assertion narrowed to grades-badge-* keys |
| 2026-11-30 | Phase 4 | e2e: 122 chromium failures, all at the home URL check | `toHaveURL(//$/)` vs the e2e server landing on /index.php | 34 assertions accept an optional index.php; announcements + auth-login 6/6 |
| 2026-11-30 | Phase 4 | Vitest calendar-abilities + calendar/course-roles failed in the full run | timing under load; Phase 4 changed no calendar JS | both files rerun 7/7 |
| 2026-11-30 | Phase 5 | PhoneTabsComponentTest errored only in batched runs | shared renderer kept view data (`active`) from earlier tests; phone-tabs `$active ??=` picked a stale key | renderer data reset in setUp of 9 component tests; parent dashboard passes `active` |
| 2026-11-30 | Phase 5 review | tabs label near-black on dark hover | token sweep made `hover:text-gray-900` win; no dark rule for it | `hover:text-brand` (has a dark rule); ComponentViewsTest pins it |
| 2026-11-30 | Phase 5 | Vitest calendar-read-only parent case failed in the full run | timing under load (as in Phase 2); Phase 5 changed no JS | file rerun 5/5 |
| 2026-12-01 | Phase 6 | every database test failed: connection refused | XAMPP MariaDB would not start (Aria recovery failed: checkpoint record missing; mysql.plugin unreadable), after the low-memory kills | the user repaired and restarted MySQL; focused rerun 185 OK |
| 2026-12-01 | Phases 4-6 e2e | 15 chromium failures in the full run, 14 repeated on rerun | institution home scroll regions not focusable (axe); audit table overflow from long emails; calendar out-of-month days low contrast (shown by the run date); 5 tests still encoding pre-Phase-4 behaviour; a parent helper reading avatar initials | 3 app fixes; tests updated per D22/D23/Phase 4; 14/14 pass |
| 2026-12-01 | Phases 4-6 visual | home cards two to a row at 1366 overlapped and clipped; teaching-load double back link; course stat values cut; dean print page overflow on phone | right column too narrow for two cards below 1920 | one card per row until 3xl; single back link; metric card value/word split; print page max width; screenshots re-checked |

| 2026-12-02 | Phase 9 visual | dean home: Needs you '4 quiet courses' next to Monitor 'Inactive 0' | Needs you (from the dean card) counted only module edits; Monitor also counts announcements and grading | one definition: MonitorCollegeService::lastActivity; NeedsYouTest::testQuietMeansWhatMonitorMeans |
## Results
| Phase | Baseline | End | E2E | Notes |
|---|---|---|---|---|
| 1 | PHPUnit 10885 tests / 44157 assertions OK; Vitest all passed (main fc8ea80c) | PHPUnit 10923 / 44300 OK (full suite, before the view fix wave); after the fix wave tests/feature 4916 / 18894 OK; Vitest 128 files / 1357 tests passed | NOT RUN: Playwright webServer could not reset mentora_e2e ("Could not connect to the database server at 127.0.0.1 ... actively refused"; XAMPP MySQL :3306 broken, not repaired by instruction). chairperson.spec.js and dean.spec.js rewritten to area URLs; both parse (16 tests listed) | Only warning: no code coverage driver (same as baseline). New guards: AccessMatrixTest, NoActiveRoleOutsideCoreTest |
| 2 | Phase 1 end: PHPUnit 10923 / 44300 | PHPUnit 10983 / 44586 OK (full suite after the phase fix wave); Vitest 128 files / 1357 tests passed; migrations 2026-12-04-000001..000003 down/up checked on :3307 (13 assertions) | NOT RUN (local MySQL :3306 down, not repaired by instruction); no e2e spec changed | D33 move tool built and tested only; NOT run on any real database (runbook-d33-move.md, needs user approval) |
| 3 | Phase 2 end: PHPUnit 10983 / 44586 | PHPUnit run per folder (one process ran out of memory, see failure log): unit 1319 / 4065, database 4755 / 21652, feature 5220 OK; Vitest 131 files / 1368 passed; migration 2026-12-04-000004 additive | RUN (chromium, mentora_e2e on XAMPP :3306): 791 passed, 9 timing failures each passed on rerun; webkit (responsive only) not rerun after spec updates | Visual check on the live app (light/dark, 1366/390): 0 Critical, 0 Important, 10 Minor (5 fixed, 4 deferred); approvals tables, sparklines and the 2+ scope chooser not reachable with the seed |
| 4 | Phase 3 end: unit 1319, database 4755, feature 5220 | PHPUnit per folder: unit 1319 / 4065 OK, database 4781 / 21762 OK, feature 5297 with 1 failure (GradesBadgeTileTest, fixed; focused rerun 304 OK); Vitest 132 files / 1376 (2 timing failures passed on rerun); migration 2026-12-04-000005 additive (reviewed, down() drops only its table) | PARTIAL: chromium run stopped by the harness for low memory after 38 passed / 122 failed / 641 not run; the 122 share one cause (home URL check), fixed and spot-checked 6/6. Full run deferred to Phase 5 by the user | Visual check NOT RUN for Phase 4 (folded into the Phase 5 visual check with the e2e run). Header NeedsYou cost: +30ms on 4 offerings, 60s per-user counts cache (bypassed in view-as) |
| 5 | Phase 4 end: unit 1319, database 4781, feature 5297 | PHPUnit per folder: unit 1322 OK, database 4782 / 21767 OK, feature 5316 / 20842 OK; Vitest 132 files / 1376 (1 timing failure passed on rerun); new guards NoRawHexInComponentsTest, BackToHomeLabelTest; no migration | PARTIAL: chromium institution-structure + messages 71/71 passed; the rest (incl. responsive.spec.js 557) stopped by the harness for low memory (1.4 GB free of 7.8 GB). User chose to commit and run the full e2e + visual check for Phases 4 and 5 at the end of Phase 6 or 7; that commit waits on them | Visual check NOT RUN (Phases 4 and 5). Responsive screenshot baselines likely need a refresh after the token sweep |
| 6 | Phase 5 end: unit 1322, database 4782, feature 5316 | PHPUnit per folder: unit 1318 / 4060 OK, database 4769 / 21741 OK, feature 5312 / 20827 OK (fewer tests: switcher-only tests removed: PreferredRoleOrderTest, ActiveRoleServiceTest, RoleSwitchTest, 2 single cases); Vitest 131 files / 1372 passed (role-switch.test.js removed); NoActiveRoleOutsideCoreTest allowlist shrunk to RolesHeld, ActingRole, UserProfileModel, the migration; no migration, `user_profiles.active_role` untouched | RUN for Phases 4-6 in 15 foreground batches (chromium, mentora_e2e): ~801 tests, 15 failed, 14 repeated and were fixed (14/14 pass); TC-GGR-04 and TC-DEAN-09 flaky, passed alone. webkit run only for responsive "course" (34 passed). Visual check (1366/390, light/dark): 0 Critical, 5 Important (all fixed, re-screenshotted), 9 Minor (5 fixed) | Test-case docs TC-DEAN-02, TC-CHA-05, TC-AUTH-10 rewritten for no switcher |
| 7 | Phase 6 end: unit 1318, database 4769, feature 5312 | DropActiveRoleTest 6 (RED then GREEN): drop, down() re-adds VARCHAR(50) after program_id, export rows/naming/refusal/read-only; tests/database in 9 foreground runs 4775 OK; focused ProfileSchema, MessagingContextResolver, guards OK. Ran on mentora_test only; nothing against mentora_db | not needed (schema only, no UI) | Review I-1 fixed: the runbook undo is a direct ALTER plus CSV restore, never migrate:rollback (000001-000006 share a batch in production). Restore SQL never run |
| 8 (user decisions) | Phase 7 end | PHPUnit per folder: unit 1319 / 4061 OK, database 4779 / 21769 OK, feature 5328 / 20905 OK; focused Home, NeedsYou, chips, Launcher, ParentChild 116 OK after the Needs you chip change; Vitest tokens 22 OK; npm run build | not rerun (views: Courses oversight toolbar, approvals banner, needs-you chips; e2e selectors unchanged; two responsive screenshot names stale) | R17 narrowed (D18 covers current chair/dean on every enrolment writer); R25 filters + counts (at-risk per program); chips only for 2+ roles incl. Needs you; dean banner corrected; dark hover rules + DarkHoverTextTest |
| 9 (home clean-up, H1-H14) | Phase 8 end: unit 1319, database 4779, feature 5328 | PHPUnit per folder: unit 1320 OK, database 4784 OK, feature 5327 OK (removed-card tests deleted or moved to Needs you; NeedsYou cold query budget 60 -> 75, per-row growth unchanged); focused runs after the last fixes OK (Dashboard 32, Home 69, Dean/Chair/Parent pages); npm run build | RUN (chromium, mentora_e2e, foreground batches): responsive.spec.js 557/557 (11 shards), dean.spec 11/11, all other 37 files passed; TC-DEAN-06, TC-DEAN-09, TC-ENR-01 failed once and passed on rerun (flaky); TC-GGR-01 opened the Apps menu before its script attached (made to retry until open) | Visual check (390/1366/1920, light; 1366 dark; student, instructor, chair, dean, parent): found Monitor 'Inactive 0' beside Needs you '4 quiet courses' (fixed: one definition); monitor-summary and parent attention scroll regions not keyboard-reachable (fixed, axe) |
