# Single identity: read inventory (active role removal)

Snapshot of branch `feat/user-profile-p1-foundation` (2141b6b2), 2026-11-24. **Re-verified on `main` fc8ea80c, 2026-11-27** (User Profile and Messages merged): every §1 row still matches; only `Routes.php:428→457` and `header.php:346-372→341-366` moved. App reads now 39 files / 79 occurrences.

Messages: no longer reads the active role (all former out-of-scope rows gone; guarded by `tests/unit/NoActiveRoleInMessagesTest.php`). `navigation_helper.php:60 messages_tile($role)` remains, fed by header's `$userRole` (handled with the header row). Messages' own dean rule `MessagingContextResolver::usableRoles` must stay in step with `RolesHeld` (Task 1.1 test).

Proposed-replacement legend: `holds(role)` = `RolesHeld` check (area already implies the role) · `forArea` = `ActingRole::forArea` (first URI segment) · `forCourse` = `ActingRole::forCourse(user, offeringId)` (= `CourseMembership::roleIn`) · `forChild` · `explicit $asRole` = caller passes the role · `RoleRank` · `remove`.

Precedent to reuse for `forArea`: `CoursePermissionFilter::actingRole($path)` (app/Filters/CoursePermissionFilter.php:63), private `area()` = `getUri()->getSegment(1)` in `AnnouncementsController:103`, `FollowUpsController:125`, `GradesController:551`; `CourseMembershipFilter` already sets `service('courseContext')->set($offering, $areaRole)` (app/Filters/CourseMembershipFilter.php:50); `GradeSignoffService::boardFor(array, ?int, string $area)` already takes the area explicitly.

## 1. Every non-Messages read/write (43 rows; the view row covers 13 sites)

| file:line | current code | decides | caller context | proposed | mark |
|---|---|---|---|---|---|
| app/Services/Auth/ActiveRoleService.php:30 | `resolve(User)`: session → profile → default, **writes** session+profile (`activate`, :50) | the one active role | everything below | `ActingRole` + `RolesHeld` | retire |
| ActiveRoleService.php:56 | `switchTo(User, role)` | switch | `RedirectController::switchRole`; tests | remove | retire |
| ActiveRoleService.php:73 | `static preferredRole(groups)`: dean, chairperson, then **first non-parent group in Shield order**, parent last | landing role | `defaultRole` :91, `Impersonation::roleFor` :238, Messaging | `RoleRank` (fixed order dean→chair→instructor→inst_admin→student→parent) | replace |
| ActiveRoleService.php:103 | `usableGroups(User)`: drops dean when no active `dean_assignments` row and holds another role | roles usable now | `resolve`, `switchTo`, Messaging | `RolesHeld` (move logic as is) | reuse |
| ActiveRoleService.php:122,124 | `session()->set('active_role')`; `profileModel->update(['active_role'])` | persistence | `resolve`, `switchTo` | remove | retire |
| app/Services/Auth/RoleAuthorization.php:17 | `allows(user, role)`: `resolve()===role && inGroup` | gate for every `role:` filter | `RoleFilter::before` :26 (all `role:` groups, `reauth`) | `holds(role)` (RolesHeld, keeps dean-assignment rule) | refactor |
| app/Filters/RoleFilter.php:26 | `$authorization->allows($user, $role)` | area entry | `role:student/instructor/dean/parent/chairperson/institutional_admin`, `reauth` | unchanged call, new semantics | reuse |
| app/Helpers/active_role_helper.php:12 | `active_role()` → `resolve(auth()->user())` | current role | views below, CourseController | remove | retire |
| app/Config/Autoload.php:91 | `'active_role'` in `$helpers` | helper load | global | remove entry | retire |
| app/Config/Routes.php:7 | `post('role/switch', RedirectController::switchRole)` | switch endpoint | header switcher JS | remove | retire |
| app/Config/Routes.php:457 | comment "role:dean also checks the dean's active assignment (ActiveRoleService)" | doc | dean group | reword to RolesHeld | refactor |
| app/Controllers/Auth/RedirectController.php:29 | `index()`: `resolve($user)` → dashboard | landing after login `/` | `GET /` (outside groups) | `RoleRank` top of `RolesHeld` | replace |
| RedirectController.php:43-62 | `switchRole()` → `switchTo` | switch | `POST role/switch` | remove | retire |
| app/Controllers/Courses/CourseController.php:96 | `urlPrefix($user, roleIn(...) ?? (active_role() ?: 'student'))` | area of course redirect | `GET {student,instructor,dean,chairperson,institution}/courses/(:num)/(:segment)` | `forCourse`, fallback `forArea` (dean/inst admin have no roleIn) | refactor |
| app/Services/Audit/AuditLogger.php:109 | `roleOf($actor)` = `resolve($actor)` when caller gave no `acting_role` (:51) | `audit_logs.acting_role` | every `auditLogger->log()` caller (web + CLI); resolves for any actor, not just the signed-in one | `forArea` for web requests, else `RoleRank`; callers already passing `acting_role` keep it | refactor |
| app/Services/Admin/Impersonation.php:159 | `$previousRole = session('active_role')` | restore on stop | `Admin\Impersonation`, `Institution\ViewAs::start` | remove | retire |
| Impersonation.php:171 | session `'active_role' => roleFor(target)` | viewed person's role | same | remove (landing via `RoleRank`) | retire |
| Impersonation.php:196,198 | restore/remove session `active_role` on `stop()` | restore | `POST impersonation/stop`, expiry | remove | retire |
| Impersonation.php:232,238 | `roleFor`: profile `active_role` else `preferredRole` | landing role | `start()` | `RoleRank` | replace |
| app/Models/Users/UserProfileModel.php:25,75 | `'active_role'` allowedField + validation rule | column | ActiveRoleService | remove (+ drop-column migration; created by `2026-10-09-000002_AddActiveRoleToUserProfiles.php`) | retire |
| app/Services/Calendar/CalendarEventService.php:160 | `announcementEvents`: `resolve()` → instructor/chair/student | announcement link area + filter | `CalendarController::events` on `{student,instructor,chairperson}/api/calendar/events` (`ParentCalendarEvents:49` overrides it) | `explicit $asRole` (controller's area) | refactor |
| app/Services/Courses/ChairpersonReviewService.php:93 | `markReviewed`: `resolve($dean)!=='dean'` → refuse | may mark reviewed | `Dean\ChairpersonReviewController::reviewed` `POST dean/chairperson-review/reviewed` only | `holds('dean')` (+ existing `collegeFor`) | replace |
| app/Services/Courses/CollegeAnnouncementService.php:574 | `mayAnnounce`: `resolve!=='dean'` → refuse | may post/edit/end | `post` :59, `ownRow` :584 (edit/end) from `Dean\CollegeAnnouncementsController` (`/dean/announcements*`) only | `holds('dean')` | replace |
| app/Services/Courses/CourseAbilities.php:37 | `viewOnly`: `RolePermissions->allows(user, perm, resolve(user))` | course tab controls editable | course views/services: modules, quiz, assignment, roster, gradebook-toolbar, grade-work, score-panel, Announcement/DiscussionService, GroupGrade/GroupsTab controllers — all under `{area}/courses/*` | `forCourse` (or `courseContext->role()`) | refactor |
| app/Services/Courses/CourseMembership.php:33 | `canAccess(user, offering)` = `canAccessAs(user, resolve(user), …)` | member of course "as active role" | only `AssessmentScopeService::canAccess:111` ← `AssessmentScope` filter on all 5 `*/api/courses` groups | `explicit $asRole` = `courseContext->role()` / `forArea` | refactor |
| app/Services/Courses/CourseService.php:91 | `listRole`: `resolve()` if self, else first held of student/instructor/chairperson | whose course list | `getCourseOfferings` :52 (course lists, calendar, schedule, dashboard, parent child pages), `DashboardService:341,711` | `explicit $asRole` (area; parent pages pass `student`) | refactor |
| app/Services/Courses/CourseViewer.php:98 | `isDeanViewer`: `inGroup('dean') && resolve==='dean'` | dean read-only view | `isReadOnlyViewer` (:82, ~12 course services/views), `urlPrefix` :110, `CourseReadAccess::canAccess:33` (← `deancourse`/`institutioncourse` filter), `CourseController:149,177`, `AssessmentService:196`, `FileAccessService:87` (`GET files/(:num)`, **no area**) | `forArea==='dean'`; files route needs `forCourse` of the file's offering | refactor |
| app/Services/Courses/FollowUpService.php:36 | `senderRole`: `resolve` ∈ {dean, chairperson} | may send / recipients | `recipientsFor` :49, :105, :142, `passDown` :205 ← `FollowUpsController` on `{instructor,dean,chairperson}/follow-ups*` (controller already has `area()`) | `explicit $asRole` | refactor |
| app/Services/Courses/GradeService.php:93 | `roleIn==='instructor' && resolve==='instructor'` | "All my sections" link on course grades | course grades tab, all course areas | `forCourse` (drop the second test) | refactor |
| app/Services/Courses/Grades/GradeOverrideRequestService.php:825 | `decidable`: `resolve($decider)` must be dean (AWAITING_DEAN) or institutional_admin (AWAITING_INSTITUTION) | may approve/reject | `approve`/`reject` from `Dean\ApprovalsController` (`/dean/approvals/*`) and `Institution\ApprovalsController` (`/institution/approvals/*`) | `explicit $asRole` (or derive from status) | refactor |
| GradeOverrideRequestService.php:950 | `requesterRole`: `resolve` instructor (assigned) or chairperson (chairs it) | requester role → chain start | `request` :61 ← `GradingSchemeController:171,228` (instructor + chairperson api/courses), `routeText` :347 | `explicit $asRole` = `courseContext->role()` | refactor |
| GradeOverrideRequestService.php:986 | `actionable`: `resolve($chair)!=='chairperson'` → null | may endorse/send back | `endorse`/`sendBack` ← `Chairperson\OverrideRequestsController` (`/chairperson/override-requests/*`) only | `holds('chairperson')` | replace |
| app/Services/Courses/Grades/GradeSignoffService.php:158 | `signOffProgram`: inst_admin ? `adminProgramIds` : `DeanAccess::canAccessProgram` | program in reach | `Dean\SignoffController::signOffProgram`, `Institution\SignoffController::signOffProgram` | `explicit $asRole` | refactor |
| GradeSignoffService.php:169 | `$admin = resolve==='institutional_admin'` (skip own section :179) | admin-own skip | same | `explicit $asRole` | refactor |
| GradeSignoffService.php:397 | `mayDecide`: `resolve` dean vs institutional_admin branch | may sign off/reopen | `signOff`, `reopen` (both Signoff controllers), `signOffProgram` | `explicit $asRole` | refactor |
| GradeSignoffService.php:526 | `who`: inst_admin ? 'administrator' : 'dean' | notification wording | `signOff`/`reopen` → `tell` | `explicit $asRole` | refactor |
| app/Services/Courses/ScheduleService.php:55 | `forUser`: `resolve` → instructor/chair/student | which classes | `ScheduleController::index` on `{student,instructor,chairperson}/schedule` | `explicit $asRole` (area) | refactor |
| app/Views/layouts/partials/header.php:3 | `$activeRole = active_role()` → `$userRole` (:4) | home link, apps, profile link, messages tile, inst menu | every app-layout page | `forArea`, fallback `RoleRank` | refactor |
| header.php:6,341-366 | `$canSwitchRole`, `data-role-switch` block | switcher UI | every page | remove | retire |
| app/Views/layouts/app.php:25 | `$hasMenu = active_role()==='institutional_admin'` | institution side menu | every page | `forArea==='institution'` | refactor |
| app/Views/pages/calendar/index.php:22; pages/dashboard/index.php:39; dashboard/partials/{announcements:6, at-risk-students:14, audit-highlights:8, grading-queue:14, inactive-courses:9, quick-access:10, college-announcements:13}; dashboard/partials/chairperson/{announcements:3, audit-highlights:3, needs-attention:10, quick-access:8} | `$userRole = esc(active_role() ?: getGroups()[0])` (13 sites) | URL prefix / layout of dashboard + calendar | `DashboardController::index` (`{student,instructor,chairperson}/dashboard`), `CalendarController::index`, `ParentCalendarController` (parent) | `forArea` (pass `$area` from controller once) | refactor |
| resources/js/shared/role-switch.js (whole); resources/js/app.js:13 | switcher POST + navigate | switch | header | remove | retire |
| app/Database/Seeds/DemoUsersSeeder.php:138 | comment "role-switching and the defaults to chairperson first-login rule" | doc | seed | reword | refactor |

Totals: refactor 22 · retire 13 · replace 6 · reuse 2.

## 2. Tests that use the active role (29 files)

| file | count | used for | rewrite |
|---|---|---|---|
| tests/database/ActiveRoleServiceTest.php | 6 | whole class: resolve/switch/persist | retire; new `RolesHeldTest` (dean-without-assignment rule) |
| tests/unit/PreferredRoleOrderTest.php | 11 | `preferredRole` order | becomes `RoleRankTest` (new fixed order) |
| tests/unit/RoleAuthorizationTest.php | 2 | only active role allowed | invert: both held roles allowed; dean w/o assignment refused |
| tests/feature/RoleSwitchTest.php | 5 | `POST role/switch` | retire (assert route 404) |
| tests/js/shared/role-switch.test.js | 16 | switcher JS | retire with the JS |
| tests/e2e/chairperson.spec.js | 4 (3 clicks :39,44,55) | dual-role switches to instructor | acts via area URL (`/instructor/dashboard`) |
| tests/e2e/dean.spec.js | 4 (3 uses :97,103,116) | dean+instructor switch; no button when single | acts via area URL; drop "no button" check |
| tests/feature/DeanRoleRoutesTest.php | 7 | switch to instructor then dean; session asserts; `$_SESSION['active_role']='dean'` | acts via area URL; dean without assignment → refused at /dean, ok at /instructor |
| tests/feature/DeanApprovalsPageTest.php | 1 (:303) | as instructor → /dean/approvals 302 | dual role now reaches it; assert own request still not decidable |
| tests/feature/DeanSignoffPageTest.php | 1 (:276) | as instructor → /dean/signoff 302 | same as above |
| tests/feature/DeanCourseViewTest.php | 2 (:334,:411) | dean switches to instructor, sees instructor view | acts via `/instructor/courses/…` URL |
| tests/feature/ParentRoleRoutesTest.php | 1 (:176) | parent+instructor switched still reaches /parent | drop the switch line |
| tests/feature/InstitutionViewAsTest.php | 2 (:206,:247) | role switch refused while viewing-as; session role restored | drop switch POST; drop session assert |
| tests/feature/ImpersonationTest.php | 4 (:267,268,292,302) | dual-role opens as chairperson; role restored | assert landing URL via RoleRank; drop session asserts |
| tests/feature/ChairpersonDashboardTabsTest.php | 1 (:41 helper, 2 callers :112-113) | dual-role dashboards | drop the session line; area URL already given |
| tests/feature/GradesEntryLinksTest.php | 1 (:174) | chair who teaches, acting as chair → no link | drop session line; acts via `/chairperson` tab |
| tests/database/AdministratorDecidesOverridesTest.php | 3 (:150,153,164) | admin+instructor asks as instructor, decides as admin | pass `$asRole` explicitly |
| tests/database/AdministratorSignsOffTest.php | 1 (:143) | admin own section skipped | pass `$asRole='institutional_admin'` |
| tests/database/AuditLogTest.php | 2 (:73) | acting_role recorded = active role | set request path / pass `acting_role`; assert forArea value |
| tests/database/CourseAbilitiesTest.php | 3 (:64-70) | chair vs instructor permission per role | use forCourse / courseContext set |
| tests/database/CourseReadAccessTest.php | 2 (:137) | teaching dean viewer only as dean | assert by area (`/dean` vs `/instructor`) |
| tests/database/CourseRoleChecksTest.php | 3 (:87,90,101) | course list follows active role | pass `$asRole` to `getCourseOfferings`/`listRole` |
| tests/database/FileAccessServiceTest.php | 2 (:418,:437) | dean vs instructor file reach | file reach by course role (forCourse) |
| tests/database/GradeOverrideRequestServiceTest.php | 1 (:525) | teaching dean can't ask as dean; asks as instructor | pass `$asRole` |
| tests/database/GradeSignoffServiceTest.php | 3 (:271,275) | dean+instructor switch | pass `$asRole` |
| tests/database/OneChairpersonTest.php | 2 (:126,128) | request as instructor | pass `$asRole='instructor'` |
| tests/database/ParentCalendarEventsTest.php | 3 (:113-122) | looking never changes parent's role / child profile | retire assertion (no state left to change) |
| tests/database/ParentDashboardServiceTest.php | 3 (:287-292) | same | retire assertion |
| tests/database/ProfileSchemaTest.php | 1 (:96) | raw INSERT includes `active_role` column | drop the column from the INSERT |

## 3. Testing conventions

- PHPUnit config: `phpunit.dist.xml` (not .xml.dist). One suite `App` = `./tests`; no `<groups>`. Bootstrap `vendor/codeigniter4/framework/system/Test/bootstrap.php`. DB env `database.tests.*` (database `tests`, user `tests_user`, prefix `tests_`, MySQLi). Dirs: `tests/unit`, `tests/database`, `tests/feature`, `tests/session`, `tests/js`, `tests/e2e`.
- `Tests\Support\DatabaseTestCase` (tests/_support/DatabaseTestCase.php): extends `CIUnitTestCase`, `use DatabaseTestTrait`, `$migrateOnce=true`, `$refresh=false`, `protected bool $isolateTests=false` (true = empty once + per-test rollback).
- `Tests\Support\RouteTestCase` (tests/_support/RouteTestCase.php): extends DatabaseTestCase, `use AuthenticationTesting` (Shield), `FeatureTestTrait` (`call` wrapped to add CSRF), `$isolateTests=true`, HTTPS on. Helpers: `loggedInAs(User)` (= `actingAs`), `step($verb,$uri,$data)` (carries session like a browser), `call($method,$path,$params)`, `withoutCsrfToken()`; tests also use `withSession([...])`, `withHeaders([...])`, `get/post`.
- DB tests log in with `auth()->login($user)`; session poked via `session()->set()` / `$_SESSION`.
- Factories (tests/_support, namespace `Tests\Support`, all static): `CourseFactory::user($group='student')`, `::offering()`, `::enroll($offeringId, $student, $status)`, `::assignInstructor($offeringId, $instructor)`, `::module/unit/items/assessment/thread/file`; `PeopleFactory::institution()`, `::plan()`, `::subscribe()`, `::person($role, $first, $last, $email, $institutionId, $active, $lastActive)`; `DeanFactory::college/department/program/term/offering`, `::dean($institution, $college, $first)`, `::chair($department, $first, $status)`; `GradeFactory::scale/scheme/systemDefault/period/category/item/score`; `AssessmentFactory::open/question/multipleChoice/shortAnswer/attempt/response/rubric`; `SisFixture`, `FakeSisConnector`, `FakeEmail`, `TestEnv`. Traits: `ParentScenario` (`buildParentScenario`, `linkParent`, `unlinkParent`, `enableMessages`), `MessagingScenario` (`buildScenario`). Second role: `$user->addGroup('instructor')` then re-fetch via `model(UserModel::class)->findById()`.
- JS: `npm test` = `vitest run` (vitest.config.js: jsdom, `tests/js/**/*.test.js`).
- e2e: `npm run e2e` = `playwright test` (playwright.config.js, testDir `tests/e2e`, webServer `node tests/e2e/support/serve.js`, health `/health`). Login helpers: `tests/e2e/support/sign-in.js` (`accounts` = student, instructor, student1-4, instructor2, parent, parentUnlinked, institutionAdmin, chairperson, dean, dean2; `adminAccount`; `submitLoginForm(page,email,password)`), `support/course.js` `signInAs(page, account, role)` (expects `/${role}/dashboard` landing — RoleRank must keep it), `openCourse(page, role, code, section)`, `courseAddress`; `support/admin.js` `signInAsAdmin`, `confirmPassword`. Seeded dual-role account: `chairperson2@mentora.test` (chairperson+instructor, DemoUsersSeeder:138).

## 4. Routes per role area (app/Config/Routes.php)

`PermissionFilter` (app/Filters/PermissionFilter.php) supports `permission:<p>@<role>`: judges only that role (`RolePermissions::allows($user,$p,$role)`, `$asRole` param at app/Services/Auth/RolePermissions.php:66); without `@` any held role counts. Used today: `courses.view@dean`, `college.monitor@dean`, `grades.approve@dean`, `grades.signoff@dean`. Note `/institution/approvals*` and `/institution/signoff*` use `permission:grades.approve` / `grades.signoff` **without** `@institutional_admin`.

- **/student** L55 `role:student, readonly`: announcements, `/`, dashboard → Dashboard::index, profile → StudentProfile, courses → CourseController::index, `courses/(:num)/(:segment)[/…]` → CourseController::redirect/view (`coursemember:student`), calendar, `api/calendar/{events, reminders…}`, schedule, grades → GradesController::index, `api/grades/courses/(:num)` → StudentCourseGrades::show; `api/courses` L86 (`permission:courses.view, coursemember:student, assessmentscope, closedoffering`): 50 routes (Overview, Announcement, Module, Resource, Discussion, Assessment, QuizAttempt, AssignmentSubmission, StudentGroup, StudentLearningItemGroup, AssessmentFeedback, GradeController, GradeReport::mine).
- **/instructor** L152 `role:instructor, readonly`: announcements, follow-ups (index/reply/done), `/`, dashboard, courses, grades, `grades/finalize-ready`, `grades/download` (GradesBulk), course redirect/view (`coursemember:instructor`), calendar, `api/calendar/*` + `announcements` → Announcement::storeFromCalendar, schedule; `api/courses` L189 (+`coursepermission`): 202 routes (all authoring: Module 26, GradingScheme 21, ActivityGroups 19, GroupSets 13, Discussion 13, QuestionGeneration 12, Assessment 12, LearningItemGroups 12, Announcement 10, Rubric 9, Question 8, GradeWork/GroupGrade/ContentTransfer 6, QuestionImportExport 5, GradeAdjustment 4, GradeFinalization/GradeReport/GradeSheet/QuestionPicker 3, OverrideRequest 2 (update/withdraw), …).
- **/dean** L429 `role:dean, readonly`: `/`, dashboard → DeanDashboard, courses → DeanCourses (`courses.view@dean`), grades + `grades/download-college` (`college.monitor@dean`), approvals index/approve/reject (`grades.approve@dean`), signoff index/program/signOff/reopen (`grades.signoff@dean`, reauth), follow-ups (index/reply/done/store), announcements index/store/update/end → CollegeAnnouncements (`college.announce`), `reports/export/(:segment)`, `reports/print` → CollegeReport, teaching-load[/(:num)], chairperson-review + `/reviewed`, monitor-college[/programs/(:num)], `api/monitor-college/(:segment)`, course redirect/view (`courses.view@dean, deancourse`); `api/courses` L490 (`courses.view@dean, deancourse, assessmentscope`): 35 read-only routes.
- **/parent** L532 `role:parent, readonly, permission:children.view`: `/`, dashboard, `children/(:num)` → ParentDashboard::child (`parentchild`), profile, `profile/notifications`, `profile/password-link`, calendar, `children/(:num)/calendar`, `children/(:num)/api/calendar/events`, grades → Grades::parentIndex, `children/(:num)/grades`, `children/(:num)/api/courses/(:num)/{overview, announcements, assessments, grades, instructor, grades/report/mine}` → ParentCourse, `children/(:num)/api/grades/courses/(:num)`, `children/(:num)/courses/(:num)/(:segment)[/(:segment)]`. Child pages = `forChild`.
- **/chairperson** L633 `role:chairperson, readonly`: announcements, `/`, dashboard, follow-ups (index/reply/done/store/pass-down), override-requests index/endorse/send-back (no permission filter), calendar + `api/calendar/*`, schedule, courses → ChairpersonCourses, grades, `grades/download-program`, monitor-program + `api/monitor-program/{snapshot, enrollment, grades, instructor-activity, at-risk, course-comparison, terms}` (`program.monitor`), course redirect/view (`coursemember:chairperson`); `api/courses` L692 (+`chairpersoncourseaudit, coursepermission`): 201 routes (same set as instructor, GradeFinalization 2).
- **/institution** L948 `role:institutional_admin`: export (3), `view-as/(:num)` → ViewAs::start; inner `readonly` L957: `/`, dashboard → Home; structure/* (colleges, departments, programs, `departments/(:num)/chairpersons`, `chairpersons/(:num)/remove`, `colleges/(:num)/deans`, `deans/(:num)/remove`) → StructureController; terms/* (+copy, close/reopen); offerings/* (+`(:num)/instructors`, `instructors/(:num)/remove`, schedule); sections/* (+`(:num)/students` add/remove); enrolments/{suggest, offering/(:num) roster/add, (:num)/status}; course redirect/view (`institutioncourse`); `api/courses` L1050: 27 read-only routes; subscription, audit[/export], integrations/*, reports/*, settings/*, approvals index/approve/reject, signoff index/program/signOff/reopen, roles + `roles/permissions`, people/* (invite, bulk, invitations, upload/*, parents links, update, deactivate/reactivate, sign-out, reset-password, `(:num)/roles`), courses/*.
- **/admin** L1187 `group:admin` (not `role:`; system admin, untouched).
- **Outside groups that read the active role**: `GET /` → RedirectController::index (resolve); `POST role/switch` → switchRole; `GET|POST reauth` (L932-933, `role:institutional_admin,dean` → RoleAuthorization); `GET files/(:num)` → FileController → `FileAccessService` → `CourseViewer::isDeanViewer`/`isReadOnlyViewer` (no area in URL); every page via `layouts/app.php` + `header.php` (`active_role()`), incl. `notifications`, `messages`, `ui-kit`. `POST impersonation/stop` writes session `active_role`.

## 5. Override chain and sign-off facts

`app/Services/Courses/Grades/OverrideRequestChain.php`: consts `AWAITING_CHAIR='awaiting_chair'`, `AWAITING_DEAN`, `AWAITING_INSTITUTION`, `RETURNED`, `APPROVED`, `REJECTED`, `WITHDRAWN`, `OPEN=[awaiting_chair, awaiting_dean, awaiting_institution, returned]`. Methods: `first(int $requesterId, string $requesterRole, array $chairIds, ?int $deanId)` (:37; chair step only when `requesterRole==='instructor'` and another chair exists), `afterChair(int $requesterId, ?int $deanId)` (:49; dean unless dean is the requester → institution), `isOpen(string)` :54, `waitingFor(string)` :60.

Requester/own-section refusals and skips:
- GradeOverrideRequestService.php:111 — `request()` tells chairs `array_diff(chairIds, [requester])`
- :171 — `resubmit()` same
- :132, :188, :974 — `ownRequest()`: only the requester may resubmit/withdraw
- :326 — `listForChair` pending excludes `requested_by = chair`
- :359 — `routeText` chair names exclude self
- :565 — `retargetChairStep` keeps chair step only if a chair other than requester remains
- :729 — `listIn` (dean/institution queues) excludes `requested_by = viewer`
- :821 — `decidable` refuses own request
- :866 — `whyItWaits` `institutionAdmins(…, [requester])`
- :921 — `tellDeanIfWaiting` notifies admins except requester
- :982 — `actionable` refuses own request (chair step)
- OverrideRequestChain.php:39 (`others = chairIds − requester`), :51 (`deanId !== requesterId`)
- GradeAuthority.php:47 — `institutionAdmins(int, string, array $except = [])`
- GradeSignoffService.php:179 — `signOffProgram` skips an admin's own section (counts `$own`)
- GradeSignoffService.php:256 — `announceReady` tells admins except the section's instructors
- GradeSignoffService.php:359, :365 — `boardFor` flags `own_section` / `own_ready` (area `institution` only)
- GradeSignoffService.php:418 — `mayDecide` refuses admin's own section ("another administrator signs it off", D4); dean may sign off own section (D3, :406)
- GradeSignoffService.php:566 — `tell` drops the actor from the audience

Tables:
- `grade_override_requests` (2026-11-04-000001): id, offering_id, student_id, requested_percentage, calculated_percentage, previous_percentage, reason, requested_by, **requester_role** VARCHAR(20), status VARCHAR(24), open_marker, endorsed_by, endorsed_at, endorse_comment, returned_by, returned_at, return_comment, decided_by, decided_at, decision_reason, created_at, updated_at; keys status, requested_by, unique (offering_id, student_id, open_marker).
- `grade_signoffs` (2026-11-05-000001): id, offering_id, signed_by, signed_at, reopened_by, reopened_at, reopen_reason, open_marker, created_at, updated_at; unique (offering_id, open_marker).
- `gradebook_records` (2026-09-28-000002 + 2026-11-05/06): id, course_offering_id, student_id, grading_scheme_id, calculated_percentage, calculated_grade_scale_item_id, is_override, overridden_percentage, overridden_grade_scale_item_id, override_reason, overridden_by, remarks ENUM(Passed/Failed/Incomplete/Withdrawn), last_calculated_at, created_at, updated_at, + inc_set_at, inc_set_by, inc_reason, inc_until, + finalized_at, finalized_by, final_percentage, final_grade_scale_item_id; unique (course_offering_id, student_id). Per-student-per-offering row: a per-entry flag (e.g. `overridden_as_role`) fits next to `overridden_by`. History: `grade_history` (id, gradebook_record_id, previous_percentage, new_percentage, reason, changed_by, changed_at). Finalization: `grade_finalizations` (id, course_offering_id, finalized_by, finalized_at, students, reopened_by, reopened_at, reopen_reason, open_marker).

## 6. Audit

`AuditLogger::log(string $action, ?User $actor = null, array $details = []): int` (app/Services/Audit/AuditLogger.php:42); `$details` keys: actor_label, acting_role, target_type, target_id, institution_id, old, new. Role: `'acting_role' => $details['acting_role'] ?? ($actor !== null ? $this->roleOf($actor) : null)` (:51); `roleOf` = `ActiveRoleService::resolve($actor)` (:107-112), '' → null. Callers that already pass `acting_role`: `Dean\CollegeReportController:73` ('dean'), `ChairpersonCourseAudit` filter :55 ('chairperson'), `ChairpersonReviewService:121` ('dean'), `CollegeAnnouncementService:663` ('dean'), `FollowUpService:436,467` (sender/recipient role), `GradeOverrideRequestService:592` ('system'). `GradeOverrideRequestService::audit` (:1081) and sign-off do not.

`audit_logs` (2026-10-09-000001): id, actor_user_id, actor_label, acting_role, impersonator_user_id, action, target_type, target_id, institution_id, ip_address, old_values, new_values, created_at; keys created_at, actor_user_id, action, institution_id, (target_type, target_id). Shown in admin audit log, institution audit (+CSV), dean monitor-college.

## 7. Notification `type` strings

`NotificationService::send(int $userId, string $type, …)` :28, `sendToMany(array $userIds, string $type, …)` :77.

| type | file:line |
|---|---|
| `backup.failed`, `backup.offsite_failed` | Services/Backup/BackupService.php:219, :285 |
| `backup.{failed,none,stale}` (`'backup.' . kind`) | Services/Notifications/NotificationTriggers.php:93 |
| `subscription.expiring/grace/read_only/expired` | NotificationTriggers.php:104-107 |
| `limit.reached`, `limit.near` | NotificationTriggers.php:137 |
| `term.ending`, `term.no_instructor` | NotificationTriggers.php:177, :185 |
| `invitation.expiring` | NotificationTriggers.php:196 |
| `sis.sync_failed` | NotificationTriggers.php:223 |
| `jobs.recovered`, `jobs.stale` | Services/Monitoring/SchedulerCheck.php:51/71, :57 |
| `ai.questions_ready`, `ai.questions_failed` | Services/Courses/Assessments/AiJobGeneration.php:335, :342 |
| `college_announcement` | Services/Courses/CollegeAnnouncementService.php:491 |
| `follow_up` | Services/Courses/FollowUpService.php:238, :295, :440, :492 (link via `linkFor($role)`) |
| `grades_reopened` | Services/Courses/Grades/GradeFinalizationService.php:353 |
| `grade_override` | Services/Courses/Grades/GradeOverrideRequestService.php:1073; Services/Institutions/ChairAssignmentService.php:209 |
| `grade_signoff` | Services/Courses/Grades/GradeSignoffService.php:259, :461, :469, :569 (link `{$area}/courses/…`) |
| `groups.placed/member_changed/leader/submitted/graded/proposal/extended/unlocked/window_closing/window_closed` | Services/Groups/GroupNotifier.php:49, 105, 120, 133, 152, 164, 177, 197-198, 237, 251 (sent :294) |
| `chairperson` | Services/Institutions/ChairAssignmentService.php:190 |
| `dean` | Services/Institutions/DeanAssignmentService.php:119 |
| `institution.export` | Services/Institutions/InstitutionExport.php:364 |
| `account_update` | Services/Notifications/MailOutbox.php:393 |
| `parent.final`, `parent.{inc,withdrawn,at_risk}`, `parent.missing`, `parent.announcement` | Services/Parents/ParentNotifier.php:120, 192, 282, 353 (sent :409) |

## 8. Enrollment / assignment write paths

| what | file:line | method | reached from |
|---|---|---|---|
| enrollments insert/re-enrol | Services/Institutions/EnrolmentService.php:221, :226 | `add()` | `Institution\EnrolmentsController::add` (`POST institution/enrolments/offering/(:num)`); `ClassSectionService::enrolInto():772` ← `addStudents` (`POST institution/sections/(:num)/students`) |
| enrollments status | EnrolmentService.php:302 | `setStatus()` | `POST institution/enrolments/(:num)/status`; `ClassSectionService::removeStudent():686` |
| enrollments complete / back | Services/Institutions/TermCloseService.php:106, :209 | `close()`, `reopen()` | `POST institution/terms/(:num)/close|reopen` |
| enrollments (SIS / CSV) | Services/Sis/SisImporter.php:610 insert, :619 update | `enrollments()` ← `run()` :128 | `Institution\Integrations::run`, scheduler, `CsvUploadService::apply():184` → `SisImporter(new UploadConnections)` :231 |
| instructor_assignments insert | Services/Institutions/OfferingService.php:416 | `assignInstructor()` :382 | `Institution\OfferingsController:108` (`POST institution/offerings/(:num)/instructors`); `SisImporter::applyStaff():1044` |
| instructor_assignments delete | OfferingService.php:458 | `unassignInstructor()` :434 | `OfferingsController:116`; `SisImporter:1092` |
| instructor_assignments clone | Services/Institutions/OfferingCopyService.php:267 | `copyOne()` (`cloneRows`) | `POST institution/terms/copy` |
| chairperson_assignments insert/reactivate/revoke-old | Services/Institutions/ChairAssignmentService.php:167, :171, :174 | `assign()` | `StructureController:183` (`POST institution/structure/departments/(:num)/chairpersons`); `SisImporter::applyStaff():1042` |
| chairperson_assignments revoke | ChairAssignmentService.php:244 | `revoke()` | `StructureController:191`; `SisImporter:1076` |
| dean_assignments end-old/insert | Services/Institutions/DeanAssignmentService.php:93, :98 | `assign()` | `StructureController:91` (create college), `:203` (`POST institution/structure/colleges/(:num)/deans`); `SisImporter::applyStaff():1035` |
| dean_assignments end | DeanAssignmentService.php:162 | `end()`; `endForPerson()` :179 | `StructureController:211`; `SisImporter:1071`; `UserAdminService::deactivate():195`, `setRoles():318` |
| Shield groups (roles held) | Services/Institutions/InvitationService.php:402 | `accept()` (`addGroup`) | `POST invitation/(:segment)`; invites from `PeopleService::invite():171-180` |
| Shield groups | Services/Sis/SisImporter.php:418 | `createPerson()` | SIS/CSV run |
| Shield groups | Services/Users/UserAdminService.php:314 | `setRoles()` (`syncGroups`) | `Admin\UsersController:165`; `PeopleService::setRoles():319` ← `Institution\PeopleController:118` (`POST institution/people/(:num)/roles`) |
| Shield group admin | Services/Admin/SystemAdminService.php:64 | `addGroup(GROUP)` | `spark admin:create` |
