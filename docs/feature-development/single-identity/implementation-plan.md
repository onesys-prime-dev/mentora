# Single Identity + Role Screen Redesign Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. **TDD:** every task writes its failing test first (superpowers:test-driven-development).

**Goal:** Every role a person holds works at once, the place picks the acting role, the switcher and `active_role` disappear, and chairperson, dean and parent screens follow the student/instructor design language.

**Architecture:** `RolesHeld` (roles a person can act in) + `ActingRole` (one role per place: area, course, child) replace `ActiveRoleService`; services that must choose take `string $asRole` from their caller. Then authority rules (self-review, flags, guards), combined pages, one home and launcher, the remaining screens, switcher removal and finally the column drop. One code path, no feature flag (D16).

**Tech Stack:** PHP 8 / CodeIgniter 4 + Shield, MySQL/MariaDB, server-rendered views + Tailwind (`resources/css/app.css`), vanilla JS modules (`resources/js`), PHPUnit, Vitest, Playwright.

**Spec:** `requirements.md` (design doc, D1-D35), `workflows.md`, `ui-ux-design.md` + `mockups/`, `decision-register.md`. Per-read facts: `read-inventory.md` (line numbers as of `feat/user-profile-p1-foundation` 2141b6b2; re-check before editing).

## Global Constraints

- Role order everywhere = `App\Services\Profiles\RoleRank::ORDER` = `['dean','chairperson','instructor','institutional_admin','student','parent']` (UP D12, reused in place, not moved).
- No code outside `app/Services/Auth/RolesHeld.php`, `app/Services/Auth/ActingRole.php` and the Messages files may read `active_role`, `ActiveRoleService`, `preferredRole(` or `usableGroups(` after Phase 1 (guard test). Messages files are never edited by this track (D34).
- Data: no account, group, assignment, parent link, preference, request, sign-off or audit row is deleted. New storage is additive. The only row rewrite is Task 2.3 (D33), and the only destructive change is Phase 7 (D10); each needs its own explicit approval before it runs.
- Copy (exact): flag badges "You raised this", "Instructor's child (at grading)"; live note "Instructor is this student's parent"; dialog banner "You raised this request. Endorsing it is recorded as self-reviewed and shown to the dean." (dean step: "…shown to the institutional administrator."; final step: "…recorded as self-reviewed."); buttons "Endorse as self-reviewed", "Approve as self-reviewed", "Sign off as self-reviewed"; guard messages "is already teaching this section", "is enrolled in this section", "is enrolled in N current sections of this department" / "…of this college"; empty home "You're all caught up".
- UI: glass widget cards (D21), `components/tabs` only with 2+ blocks (D25/D26), shared `courses/partials/course-card.php`, new `components/error-state` and `components/button`, status tokens in `app.css` with dark-mode values. Every new raw colour needs a token.
- Tests: `env 'database.tests.port=3307' 'database.tests.hostname=127.0.0.1' vendor/bin/phpunit`; `npm test`; `npm run e2e` (record NOT RUN if it cannot run). Config file is `phpunit.dist.xml`.
- **Commits (user, 2026-11-27):** each phase ends with tests + regression + review + summary, then Claude commits the phase, branches the next phase from it and continues without waiting; Claude pushes at the end. Base of Phase 1 = `main` fc8ea80c. Implementer subagents never commit; the controller commits once per phase. The D33 move run and Phase 7 still stop for explicit approval.

## Review Focus

1. A person who holds a role but lacks its assignment (dean without college, chair whose department was removed, parent with no active link) must be refused in that area exactly as today, while their other roles keep working. → Task 1.2 `testDeanWithoutCollegeRefusedAtDeanButTeaches`, Task 1.6 matrix rows.
2. A request with no area in its URL (`GET files/(:num)`, `/notifications`, `/messages`, `/`, CLI jobs) must still resolve a sensible role or none, never throw. → Task 1.3 `testNoAreaFallsBackToHighestHeld`, Task 1.4 `testFileOfCourseYouTeachOpensAsInstructorForTeachingDean`, Task 1.5 `testCliAuditRoleIsNull`.
3. Two tabs open in different areas at once (chair tab + instructor tab) must each act as their own area with no cross-talk (no shared session role). → Task 1.6 `testTwoAreasInOneSessionDoNotInterfere`.
4. A multi-role person must never see controls of a role on a page belonging to another (e.g. chair-only grade buttons on the instructor course URL). → Task 1.4 `testCourseAbilitiesFollowCourseRoleNotHighestRole`.
5. An old bookmark or notification link to a removed/merged page must land on its new place with the same record, not a 404. → Task 3.9 `testEveryRetiredRouteRedirects`.

---

## Inventory and marks

The full per-read table (43 rows: 22 refactor, 13 retire, 6 replace, 2 reuse) and the 29 test files are in `read-inventory.md` §1-§2; each row is owned by the task named here.

| Area | Items | Mark | Task |
|---|---|---|---|
| Core | `ActiveRoleService::usableGroups` | reuse (moved into `RolesHeld`) | 1.1 |
| Core | `preferredRole`, `RedirectController::index`, `Impersonation::roleFor` | replace (`RoleRank`) | 1.1, 1.5 |
| Core | `RoleAuthorization::allows`, `RoleFilter` | refactor / reuse | 1.2 |
| Course | `CourseController:96`, `CourseAbilities:37`, `CourseMembership:33`, `CourseService:91`, `CourseViewer:98`, `GradeService:93` | refactor | 1.4 |
| Grades | `GradeOverrideRequestService:825,950,986`, `GradeSignoffService:158,169,397,526` | refactor/replace | 1.4 |
| Other services | `CalendarEventService:160`, `ScheduleService:55`, `FollowUpService:36`, `ChairpersonReviewService:93`, `CollegeAnnouncementService:574` | refactor/replace | 1.4 |
| Audit, impersonation | `AuditLogger:109`, `Impersonation:159-238` | refactor / retire | 1.5 |
| Views | `header.php:3`, `layouts/app.php:25`, 13 dashboard/calendar view sites | refactor | 1.3 (Phase 4 rebuilds them) |
| Switcher | `header.php:6,341-366`, `role-switch.js`, `app.js:13`, `POST role/switch`, `switchRole`, `switchTo`, `active_role()` helper, `Autoload:91`, session key | retire | 6.1 |
| Column | `user_profiles.active_role`, `UserProfileModel:25,75` | retire | 7.1 |
| Chair/dean/parent screens | all, per D31 verdicts | replace/merge/redesign/keep/retire | Phases 3-5 |

---

## Phase 1: Roles held, the place picks the role (no visible change)

**Objective:** access and every non-Messages decision no longer read the active role; a single-role person sees no change; a multi-role person reaches every area without switching. Switcher stays visible (it now only navigates). **Rollback:** revert the phase branch; no data touched.

### Task 1.1: `RolesHeld`

**Files:** Create `app/Services/Auth/RolesHeld.php`; Test `tests/database/Auth/RolesHeldTest.php`; Modify `tests/unit/PreferredRoleOrderTest.php` → retire (its order moves to `RoleRank`, already tested in `tests/unit/Profiles/RoleRankTest.php`).

**Interfaces:** Produces `RolesHeld::for(User $user): list<string>` (RoleRank order; `usableGroups` rule moved verbatim: drop `dean` when `DeanAssignmentModel::collegeOfDean()` is null and another role is held); `RolesHeld::holds(User $user, string $role): bool`; `RolesHeld::highest(User $user): ?string`. Pure reads, never writes session or DB.

- [ ] Step 1: failing tests `testRolesInRankOrder` (instructor+parent+chairperson → `['chairperson','instructor','parent']`), `testUnassignedDeanWithOtherRoleDropsDean`, `testDeanOnlyKeepsDeanWithoutAssignment`, `testNeverWritesSessionOrProfile` (assert `session('active_role')` null and `user_profiles.active_role` unchanged after calls), `testSystemAdminHoldsNoInstitutionRole`, `testMatchesMessagingRoles` (for each fixture user, `RolesHeld::for` as a set equals `MessagingContextResolver::roles(User)` — keeps the two dean rules in step per the Messages coordination note §3.3; no Messages code changes).
- [ ] Step 2: run → FAIL (class missing). Step 3: implement. Step 4: run → PASS.

### Task 1.2: Route gate = holds the role

**Files:** Modify `app/Services/Auth/RoleAuthorization.php` (use `RolesHeld::holds`), `app/Config/Routes.php:457` comment; Test `tests/unit/RoleAuthorizationTest.php` (invert), `tests/feature/DeanRoleRoutesTest.php`, `ParentRoleRoutesTest`, `DeanApprovalsPageTest:303`, `DeanSignoffPageTest:276` (rewrite per inventory §2).

- [ ] Step 1: tests `testBothHeldRolesAllowedWithoutSwitch`, `testUnheldRoleRefused`, `testDeanWithoutCollegeRefusedAtDeanButTeaches` (302 at `/dean/dashboard`, 200 at `/instructor/dashboard`), `testInstructorDeanReachesDeanApprovalsButCannotDecideOwnRequest` (Phase 2 changes the second half; here it stays refused).
- [ ] Step 2: FAIL. Step 3: implement. Step 4: PASS.

### Task 1.3: `ActingRole` and the page role

**Files:** Create `app/Services/Auth/ActingRole.php`; Modify `app/Controllers/Auth/RedirectController.php::index`, `app/Views/layouts/partials/header.php:3-4`, `app/Views/layouts/app.php:25`, the 13 view sites of inventory row `pages/calendar/index.php:22 …` (controllers pass `$area`); Test `tests/unit/Auth/ActingRoleTest.php`, `tests/feature/Auth/PageRoleTest.php`.

**Interfaces:** Produces `ActingRole::forArea(User $user, string $segment): ?string` (segment→role map `student, instructor, chairperson, dean, parent, institution→institutional_admin`; returns the role only if `RolesHeld::holds`), `ActingRole::forRequest(User $user, \CodeIgniter\HTTP\IncomingRequest $request): ?string` (= `forArea` of URI segment 1, else `RolesHeld::highest`), `ActingRole::forCourse(User $user, int $offeringId): ?string` (= `CourseMembership::roleIn`), `ActingRole::forChild(User $user, int $studentId): ?string` (`'parent'` when an active link exists, else null). Precedents to fold in: `CoursePermissionFilter::actingRole` (:63), private `area()` helpers in Announcements/FollowUps/Grades controllers.

- [ ] Step 1: tests `testAreaRoleOnlyWhenHeld`, `testInstitutionSegmentMapsToInstitutionalAdmin`, `testNoAreaFallsBackToHighestHeld`, `testCourseRoleIsRoleIn`, `testChildRoleNeedsActiveLink`; feature `testLandingIsHighestHeldRoleDashboard` (chair+instructor → `/chairperson/dashboard`, keeps e2e `signInAs` landing), `testHeaderAppsFollowAreaNotSavedRole` (saved `active_role='instructor'`, open `/chairperson/dashboard` → chairperson tiles), `testInstitutionMenuOnlyInInstitutionArea`.
- [ ] Step 2: FAIL. Step 3: implement; header/app layout compute `$userRole = ActingRole::forRequest(...)`. Step 4: PASS.

### Task 1.4: Services take the acting role

**Files:** Modify every service row of inventory §1 marked `explicit $asRole`, `forCourse`, `holds(role)` (CourseController, CourseAbilities, CourseMembership, CourseService, CourseViewer, GradeService, GradeOverrideRequestService `decidable/requesterRole/actionable`, GradeSignoffService `signOffProgram/mayDecide/who`, CalendarEventService, ScheduleService, FollowUpService, ChairpersonReviewService, CollegeAnnouncementService, FileAccessService path) and their controllers (pass `ActingRole::forRequest` or the area they already compute). Tests: rewrite the database tests of inventory §2 (pass `$asRole` instead of setting the session) and add the ones below in the matching existing test files.

**Interfaces:** new trailing parameter `string $asRole` on: `CourseService::getCourseOfferings(..., string $asRole)`, `CourseMembership::canAccess(User, int, string $asRole)`, `CourseViewer::isDeanViewer(User, string $asRole)`, `CourseAbilities::viewOnly(User, int $offeringId, string $perm)` (uses `forCourse`/`courseContext->role()`, no new param), `GradeOverrideRequestService::approve/reject(..., string $asRole)` and `request(..., string $asRole)`, `GradeSignoffService::signOff/reopen/signOffProgram(..., string $asRole)` (mirror existing `boardFor(..., string $area)`), `CalendarEventService::announcementEvents(..., string $asRole)`, `ScheduleService::forUser(User, string $asRole)`, `FollowUpService::senderRole(User, string $asRole): ?string`. `holds('dean')` in ChairpersonReviewService/CollegeAnnouncementService; `holds('chairperson')` in `actionable`. Behaviour for single-role people unchanged; requester-skip rules unchanged in this phase.

- [ ] Step 1: tests `testCourseAbilitiesFollowCourseRoleNotHighestRole` (chair teaching course X: instructor controls at `/instructor/courses/X`), `testTeachingDeanSeesInstructorViewAtInstructorUrl`, `testFileOfCourseYouTeachOpensAsInstructorForTeachingDean`, `testAdminInstructorDecidesAsAdminRequestsAsInstructor`, `testScheduleFollowsArea`, `testFollowUpSenderRoleFromArea`, plus every §2 rewrite.
- [ ] Step 2: FAIL. Step 3: implement, one service at a time. Step 4: PASS.

### Task 1.5: Audit role and impersonation without role state

**Files:** Modify `app/Services/Audit/AuditLogger.php:51,107-112` (`roleOf` = `ActingRole::forRequest` for web requests, `null` for CLI; never writes), `app/Services/Admin/Impersonation.php:159-238` (drop `previous_role`, `active_role` session writes and `roleFor`; landing = `RolesHeld::highest(target)` dashboard); Tests `tests/database/AuditLogTest.php`, `tests/feature/ImpersonationTest.php`, `InstitutionViewAsTest.php` (per §2).

- [ ] Step 1: tests `testAuditRecordsAreaRole`, `testCliAuditRoleIsNull`, `testAuditOfOtherActorDoesNotWriteTheirProfile`, `testViewAsWritesNothingForTarget` (target `user_profiles.active_role` unchanged), `testViewAsLandsOnTargetHighestRole`, `testStopViewAsLeavesNoRoleKeys`.
- [ ] Step 2: FAIL. Step 3: implement. Step 4: PASS.

### Task 1.6: Access matrix and the no-active-role guard

**Files:** Create `tests/feature/Auth/AccessMatrixTest.php`, `tests/unit/Auth/NoActiveRoleOutsideCoreTest.php`.

- [ ] Step 1: `AccessMatrixTest` data provider: each role (6) × one GET per area group (student, instructor, chairperson, dean, parent, institution) for single-role users = today's expectation (200 own area, 302/403 elsewhere); multi-role users (chair+instructor, dean+instructor+parent, admin+instructor, student+instructor) = union of their single-role rows, never more; `testTwoAreasInOneSessionDoNotInterfere` (alternate GETs `/chairperson/courses` and `/instructor/courses` in one session, each renders its own list). `NoActiveRoleOutsideCoreTest`: scan `app/`, `resources/js` for `active_role|ActiveRoleService|preferredRole\(|usableGroups\(` and allow only: `RolesHeld.php`, `ActingRole.php`, Messages files, `ActiveRoleService.php`, `active_role_helper.php`, `Autoload.php`, `RedirectController::switchRole`, `header.php` switcher block, `role-switch.js`, `app.js`, `UserProfileModel.php`, the migration (the allowlist shrinks in Phases 6 and 7).
- [ ] Step 2: run → PASS expected after 1.1-1.5 (if FAIL, fix the read it names).

### Phase 1 completion
Full PHP suite, `npm test`, e2e (`chairperson.spec.js`, `dean.spec.js` rewritten to area URLs per §2) or NOT RUN; code review (superpowers:requesting-code-review); `test-strategy.md` results; summary; commit message `refactor(auth): roles held, the place picks the role; no access reads the active role`; **stop**.

---

## Phase 2: Authority rules

**Objective:** D6/D32 self-review with routing to the requester, D7/D35 flag, D17-D19 guards + report, D11 role chips. **Rollback:** revert branch; additive columns stay harmless (down migrations drop only the new columns); Task 2.3's move has its own reverse script.

### Task 2.1: Self-review routing and flag

**Files:** Migration `app/Database/Migrations/2026-12-xx-000001_AddSelfReviewFlags.php` (additive: `grade_override_requests.endorsed_self TINYINT(1) DEFAULT 0`, `decided_self TINYINT(1) DEFAULT 0`; `grade_signoffs.signed_self TINYINT(1) DEFAULT 0`); Modify `OverrideRequestChain.php:37-52` (`first()` keeps the requester among chairs; `afterChair()` returns `AWAITING_DEAN` whenever a dean exists), `GradeOverrideRequestService` refusals at :111, :171, :326, :359, :565, :729, :821, :866, :921, :982 (requester now included; decisions on own request set the `*_self` column), `GradeSignoffService` :179, :359-365, :418 (admin own section allowed, `signed_self=1`), `GradeAuthority::institutionAdmins` callers; audit details gain `self_reviewed: true`. Tests: `tests/database/OverrideRequestChainTest.php` (rewrite), `GradeOverrideRequestServiceTest`, `AdministratorDecidesOverridesTest`, `AdministratorSignsOffTest`, `OneChairpersonTest`, `GradeSignoffServiceTest`.

- [ ] Step 1: tests `testSoleChairOwnRequestWaitsAtChairStep`, `testChairEndorsesOwnRequestFlagged`, `testDeanOwnRequestGoesToDean`, `testDeanApprovesOwnRequestFlagged`, `testAdminDecidesOwnRequestFlagged`, `testAdminSignsOffOwnSectionFlagged`, `testSelfReviewAudited`, `testOtherChairStillDecidesWhenTwoChairs` (unchanged).
- [ ] Step 2: FAIL. Step 3: implement. Step 4: PASS.

### Task 2.2: "Instructor's child" stored + live note

**Files:** Migration `…_AddInstructorChildFlags.php` (additive: `gradebook_records.graded_by_parent TINYINT(1) DEFAULT 0` set when `overridden_by`/finalization writes; `grade_override_requests.requester_is_parent TINYINT(1) DEFAULT 0`); Create `app/Services/Parents/InstructorChild.php` with `isParentOf(int $instructorId, int $studentId): bool` (active `parent_student_links`); Modify grade write points (override, finalization, request creation); Test `tests/database/Parents/InstructorChildTest.php`.

- [ ] Step 1: tests `testFlagStoredWhenParentGrades`, `testFlagNotStoredWithoutLink`, `testStoredFlagSurvivesUnlink`, `testLiveNoteWhenLinkAddedLater`, `testOnlyParentInstructorNamedWithCoInstructors`, `testChairOverseeingOwnChildNotFlagged`.
- [ ] Step 2: FAIL. Step 3: implement. Step 4: PASS.

### Task 2.3: One-time move of open requests (D33) — **runs only after the user approves this task's data plan**

**Files:** Create `app/Commands/MoveSelfSkippedRequests.php` (`spark grades:move-self-skipped [--dry-run] [--revert]`), migration `…_CreateOverrideRequestMoves.php` (`override_request_moves`: id, request_id, previous_status, new_status, moved_at, reverted_at); Test `tests/database/Grades/MoveSelfSkippedRequestsTest.php`.

**Data plan (for approval):** select open requests (`status IN awaiting_dean, awaiting_institution`) whose requester holds the skipped step for that offering (chair of its department with status past chair; dean of its college with `awaiting_institution`); record each row in `override_request_moves`; set `status` to the requester's step; notify the requester ("A request you raised now waits for your decision") and the previous queue's people ("This request moved back to its requester"). `--dry-run` prints the rows; `--revert` restores `previous_status` for rows not decided since. No row deleted.

- [ ] Step 1: tests `testDryRunChangesNothing`, `testMovesOnlySkippedOpenRequests`, `testRecordsPreviousStatus`, `testRevertRestores`, `testDecidedRequestsUntouched`.
- [ ] Step 2: FAIL. Step 3: implement. Step 4: PASS. Step 5: user approves the dry-run output, then runs it (Claude does not run it on a real database).

### Task 2.4: Enrollment and assignment guards + report (D17-D19)

**Files:** Create `app/Services/Institutions/RoleConflicts.php` with `enrolBlockedReason(int $userId, int $offeringId): ?string`, `assignInstructorBlockedReason(int $userId, int $offeringId): ?string`, `assignChairBlockedReason(int $userId, int $departmentId): ?string`, `assignDeanBlockedReason(int $userId, int $collegeId): ?string`, `existingConflicts(int $institutionId): list<array>`; call them in every write path of inventory §8 (EnrolmentService::add, ClassSectionService::enrolInto, SisImporter::enrollments/applyStaff, OfferingService::assignInstructor, OfferingCopyService::copyOne (skip + report), ChairAssignmentService::assign, DeanAssignmentService::assign); report page `institution/reports/role-conflicts` (reuse Reports controller, `data-table`). Tests `tests/database/Institutions/RoleConflictsTest.php`, `tests/feature/Institution/RoleConflictsReportTest.php`, importer row-error test in `SisImporterTest`.

- [ ] Step 1: tests per rule with the exact messages from Global Constraints; `testCurrentTermOnlyForAssignment`, `testImportRowErrorOthersImported`, `testExistingPairsListedNotChanged`.
- [ ] Step 2: FAIL. Step 3: implement. Step 4: PASS.

### Task 2.5: Notification role chips (D11)

**Files:** Create `app/Services/Notifications/NotificationRoles.php` with `const MAP` (every type of inventory §7 → role or `null`; `grade_override`/`grade_signoff`/`follow_up` resolve from the stored link's first segment), `labelFor(array $notification): ?string` (child name for `parent.*`); Modify notification list view + `NotificationService::email` subject prefix `[Label] `; Test `tests/unit/Notifications/NotificationRolesTest.php` (`testEveryTypeSentInCodeIsMapped` scans `send(`/`sendToMany(` callers for literal types and fails on unmapped), `tests/feature/NotificationsChipTest.php`.

- [ ] Steps 1-4 as above.

### Phase 2 completion
As Phase 1; plus migration up/down on :3307; commit message `feat(grades): self-review routing and flags, instructor's-child flag, role conflict guards, notification role labels`; **stop**. Task 2.3 run happens only on the user's word.

---

## Phase 3: Shared components and combined pages

**Objective:** D25-D29, D31 merges. **Rollback:** revert branch; redirects go with it; trend snapshot table (additive) stays harmless.

### Task 3.1: Shared pieces
**Files:** Create `app/Views/components/error-state.php` (params `title`, `text`, `retryUrl`), `app/Views/components/button.php` (params `label`, `variant` primary|outline, `size` sm|md, `href`|`type`, `attrs`); status tokens in `resources/css/app.css` (`--color-warn #946200`, `--color-danger #C33939`, `--color-success #2B7549`, `--color-neutral #646464` + `-tint` variants and dark values) and Tailwind theme names; add both components to `pages/ui-kit/index.php`. Test `tests/feature/Components/ErrorStateTest.php`, `ButtonTest.php` (render, roles, focus ring class present).

### Task 3.2: Tabbed page helper
**Files:** Create `app/Services/Navigation/PageBlocks.php` with `for(User $user, string $page): list<array{key:string,label:string,role:string,url:string}>` (own work first, then oversight in RoleRank order; pages: courses, grades, approvals, signoff, followups, teachingload) and a view partial `app/Views/components/page-blocks.php` (renders `components/tabs` only when `count > 1`, else nothing). Test `tests/database/Navigation/PageBlocksTest.php` (`testSingleBlockNoTabs`, `testOwnWorkFirstThenRank`, `testParentChildBlocksForGrades`).

### Task 3.3: Courses (`/courses`)
Combined page per D25 using `page-blocks` + `course-card`; each block's data from today's services with that block's `$asRole`; old `{area}/courses` index routes 301 → `/courses?tab=<key>`. Tests `tests/feature/Courses/CombinedCoursesTest.php` (single role no tabs, chair+instructor two tabs, opening a card in tab X uses role X's course URL).

### Task 3.4: Grades (`/grades`)
D26: underline tabs replace the brand-tint pill bar in `pages/grades/index.php`; pickers row; sub-lists as pills; parent tab per child. Tests in `GradesEntryLinksTest` + new `CombinedGradesTest`.

### Task 3.5: Approvals and Sign-off (`/approvals`, `/signoff`)
Merge dean/admin/chair pages; D27 badges and dialog banner + action names (Global Constraints copy); live note + stored badge from Task 2.2. Tests `CombinedApprovalsTest` (`testSelfRaisedRowShowsBannerAndActionName`, `testSignOffOwnSectionButtonName`, `testChairEndorsesFromDepartmentTab`). Fix the missing `permission:…@institutional_admin` and the chair page's missing permission filter (inventory §4) with tests.

### Task 3.6: Calendar and Schedule
One calendar (`/calendar`) with role colour chips (`aria-pressed`), events from each held role's source with that role's `$asRole`; Schedule gains `<h1>`, panel, phone layout, error state, same chips. JS `resources/js/pages/calendar/role-chips.js` + `tests/js/pages/calendar/role-chips.test.js` (`hides events of an unpressed chip`, `no chips with one role`, `state not persisted`).

### Task 3.7: Monitor with trends
Merge `chairperson/monitor-program` + `dean/monitor-college` into `/monitor` (Monitor College layout). Trend data: migration `…_CreateMonitorSnapshots.php` (`monitor_snapshots`: id, scope_type program|college, scope_id, term_id, week_start DATE, sections, avg_progress, at_risk, inactive; unique scope+term+week) + `spark monitor:snapshot` scheduled weekly (register in the existing scheduler). Metric cards show change vs previous week; Compare bar chart (inline SVG, table toggle); "No trend yet" when < 2 snapshots. Tests `MonitorSnapshotTest`, `CombinedMonitorTest`.

### Task 3.8: Announcements, Follow-ups, Teaching load
One Announcements page; "New announcement" offers each level the person may post (course/department/college). Follow-ups with page-blocks for two sending roles. Teaching load gains chairperson scope (department) + error state on the per-instructor view. Tests per page.

### Task 3.9: Redirect map
**Files:** `app/Config/Routes.php` redirects for every retired route (list in this task's test); Test `tests/feature/Navigation/RetiredRoutesTest.php::testEveryRetiredRouteRedirects` (data provider of old URI → new URI incl. query, keeps ids).

### Phase 3 completion
As Phase 1; visual check of each page against `mockups/` in light and dark, phone width; commit message `feat(ui): combined Courses, Grades, Approvals, Sign-off, Calendar, Monitor and shared components`; **stop**.

---

## Phase 4: One home, launcher, account menu, child dashboard

**Objective:** D2, D3, D13, D22-D24, D30, D15. **Rollback:** revert branch; `dashboard_layouts` table stays harmless.

### Task 4.1: "Needs you"
**Files:** Create `app/Services/Dashboard/NeedsYou.php` with `for(User $user, int $limit = 7): array{items: list<array{tier:int,role:string,label:string,title:string,meta:string,url:string,due:?string,since:string}>, total:int}`; sources per role (approvals/endorsements/sign-offs/follow-up replies/chair reviews → tier 1; own deadlines ≤ 7 days → tier 2; at-risk, child alerts, blocked-role notice → tier 3); order tier, deadline, age. Test `tests/database/Dashboard/NeedsYouTest.php` (`testTiersThenDeadlineThenAge`, `testCapSevenWithTotal`, `testBlockedDeanShowsOneNotice`, `testEmptyAllCaughtUp`, `testCountsMatchLauncher`).

### Task 4.2: Home `/`
One home for every role mix (D22): identity rail (profile card listing roles in RoleRank order + top role section), tall "Needs you", other role sections; glass cards; phone tabs "Needs you" + one per role. Old `{area}/dashboard` 301 → `/`; `RedirectController::index` renders home. The admin home becomes the "Institution" section (D8, D31); the Administration area keeps its side menu. Update e2e `signInAs` landing expectation to `/`. Tests `HomeTest` (single role sees one section, three roles in rank order, view-as read-only).

### Task 4.3: Edit dashboard (D3)
Migration `…_CreateDashboardLayouts.php` (`dashboard_layouts`: user_id PK, layout JSON, updated_at); `DashboardLayout::for(User): list<string>` merging saved order with current widgets (new role widgets at default position, lost ones dropped); edit mode buttons (Hide/Show, Move up/down, Reset; none on "Needs you"); hidden during view-as. Tests DB + JS `tests/js/dashboard/edit-mode.test.js`.

### Task 4.4: Launcher and account menu
`navigation_helper.php::global_apps()` → `launcher_groups(User $user): array{everyday:list, tools:list}` (D23) with counts from `NeedsYou`; account menu per D24 (no switcher yet removed — Phase 6), roles line, Help disabled "Coming soon". Red dot (D15) via `ProfileNudge::needsDot(User): bool` (teaching a section this term and `user_profiles.consultation_hours` or `office_location` empty; false when `checklist_dismissed_at` is set — the UP dismissal written by `ProfileController::dismissChecklist`; false during view-as, read-only institution, system admin). UP data is on main since fc8ea80c. Tests `LauncherTest`, `ProfileNudgeTest`.

### Task 4.5: Child dashboard
`/parent/children/(:num)` renders the D30 glass dashboard (child card, Courses with shared course card in "standing" mode, Needs attention, Deadlines); `course-card.php` gains `mode` param (`progress`|`standing`); parent `course-card` partial retired; `portal-off`/`not-linked` become blocked states. Tests `ParentChildDashboardTest`.

### Phase 4 completion
As Phase 3; commit message `feat(home): one home with Needs you, edit mode, task launcher and child dashboards`; **stop**.

---

## Phase 5: Remaining screens

**Objective:** the D31 "keep, restyle" and "redesign" screens in the shared language. **Rollback:** revert branch (views only).

Each task: management-page pattern (`back-link`, white panel, `page-head`, `toolbar`/`data-table`), `components/error-state` for load failures, `components/button`, status tokens instead of raw hex; a feature test asserting the `<h1>`, the empty and error states render, and that the view contains none of the raw-hex classes the inventory lists for it (`text-[#`/`bg-[#` grep in the rendered HTML).

- **Task 5.1 Teaching load** (`dean/teaching-load`, `…/(:num)`, chairperson department scope from Task 3.8): add the missing error branch. Test `TeachingLoadPageTest`.
- **Task 5.2 Chairperson review** (`dean/chairperson-review`): restyle; pending reviews already feed "Needs you" (Task 4.1). Test `ChairpersonReviewPageTest`.
- **Task 5.3 Reports** (`dean/reports/*`, institution reports): behind the Reports tile; print page keeps its print stylesheet (no layout). Test `ReportsPageTest`.
- **Task 5.4 Follow-ups**: tabs from `page-blocks` only with two sending roles. Test in `FollowUpsPageTest`.
- **Task 5.5 Course heads**: parent child course pages and the dean/admin read-only course view use `page-header` consistently; no `components/back` left on chair/dean/parent screens (grep test `testNoLegacyBackComponentOnRoleScreens`).

Phase 5 completion as Phase 3; commit message `feat(ui): chairperson, dean and parent screens in the shared design language`; **stop**.

---

## Phase 6: Remove the switcher — D34 gate met (Messages merged to main, fc8ea80c; `NoActiveRoleInMessagesTest` guards it)

### Task 6.1
Delete `header.php` switcher block, `resources/js/shared/role-switch.js`, `app.js:13` import, `POST role/switch` route, `RedirectController::switchRole`, `ActiveRoleService.php`, `active_role_helper.php`, `Autoload.php:91` entry; remove `tests/feature/RoleSwitchTest.php` (replace with `testRoleSwitchRouteIs404`), `tests/js/shared/role-switch.test.js`, `tests/database/ActiveRoleServiceTest.php`; shrink the guard allowlist to `RolesHeld.php`, `ActingRole.php`, `UserProfileModel.php`, the migration. Stop writing the column anywhere. Commit message `refactor(auth): remove the role switcher and ActiveRoleService`; **stop**.

---

## Phase 7: Drop `user_profiles.active_role` — **destructive, needs the user's explicit approval**

**Data plan (for approval):** the column holds only a cached choice that nothing reads after Phase 6. Before running: export `id, user_id, active_role` to `writable/backups/active_role-YYYYMMDD.csv` (spark command `profiles:export-active-role`). Migration `…_DropActiveRoleFromUserProfiles.php`: `up()` drops the column; `down()` re-adds `VARCHAR(40) NULL` (empty; the CSV can restore values). (`UserProfileModel` allowedFields and validation entries were already removed in Phase 6.) Remove the `ProfileSchemaTest:96` column, `MessagingContextResolverTest:271` (writes `active_role` to prove Messages ignores it — drop that line and keep the test), guard allowlist entries (`UserProfileModel.php` and the migration). Tests: `testColumnGone`, `testDownReaddsColumn`. Commit message `chore(db): drop the unused active_role column`; **stop**.
