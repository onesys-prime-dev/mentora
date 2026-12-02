# Single identity + role screen redesign: requirements and design

Status: **draft for approval** (Stage 2, 2026-11-24, builder check folded in). Decisions D1-D35 in `decision-register.md`; screens in `ui-ux-design.md` and `mockups/`; flows in `workflows.md`; code facts in `existing-implementation-audit.md`.

## 1. Intent

One identity per person. Every role a person holds works at once, ordered highest first, and the app never asks them to pick a role. Today the role switcher gates every chairperson, dean and parent area (`RoleAuthorization`: active role === route role), so a chairperson who teaches, or an instructor who is a parent, must switch to see the other half of their work, and Messages, grading and audit quietly depend on whichever role was last picked. The user wants the experience "basic and lazy": the app tells you what needs doing.

The same track rebuilds the chairperson, dean and parent screens in the student/instructor design language (UP D11), because removing the switcher rebuilds those dashboards anyway.

## 2. Goals, non-goals, anti-goals

**Goals**
- G1 No role switcher, no `ActiveRoleService`, no `active_role` session key, and finally no `user_profiles.active_role` column (D10).
- G2 Each action runs as exactly one role, chosen by the place (D1, D20). No powers blend across roles.
- G3 One home, one launcher and combined task pages for any mix of roles (D2, D4, D8, D22-D30).
- G4 Chairperson, dean and parent screens look and behave like the student/instructor screens (D12, D21, D31).
- G5 Every phase leaves every role working and can be reverted alone (D16).

**Non-goals**
- Messages' own `active_role` reads (Messages track, its D4/D20).
- The profile and account settings screens (User Profile track), except the avatar/menu badge (D15, D24).
- Multi-institution accounts (one institution per account today).
- System admin screens (separate layout, `group:admin`).

**Anti-goals** (failure even if it works)
- A hidden switcher: any remembered tab, filter or "lens" that acts like an active role (D9, D25, D28).
- Any person gaining access they would not have had under their roles (privilege escalation through combined roles).
- Deleting or rewriting accounts, role assignments, parent links, preferences or history. The only destructive step is the final column drop, separately approved (D10).
- A one-role person's experience getting worse or busier than today.

## 3. Constraints
- CodeIgniter 4, Shield groups as "roles held"; assignment tables give scope (instructor, chairperson per department, dean per college, parent-student links). Chairperson and dean are mutually exclusive.
- Server-rendered views, Tailwind tokens in `resources/css/app.css` with manual dark-mode remaps; components in `app/Views/components`.
- Responsive conventions from the responsive rollout (`feat/responsive-*`).
- Tests: PHPUnit on the scratch MariaDB :3307; Playwright may not run locally (recorded NOT RUN).
- Claude does not commit on this track; the user commits each phase.

## 4. Approaches considered

**How "the place picks the role" is built** (D20, chosen A)
- **A, chosen:** central `RolesHeld` (roles held, `RoleRank`, unassigned-dean rule) + `ActingRole` resolver per kind of place (area, course, child); services take the acting role as an argument. One place decides; works for combined pages with several roles in one request and for background jobs.
- B: fix each of ~40 reads inline. Rejected: 40 slightly different answers, drift.
- C: request-scoped `acting_role()` set from the route. Rejected: fails combined pages (several roles per request) and jobs; hidden global state.

**How it rolls out** (D16, chosen A)
- **A, chosen:** in place, foundations first, no flag; each phase a normal release, revert = revert the phase branch.
- B: per-institution flag for everything. Rejected: two full paths, doubles tests, keeps the active role alive.
- C: flag only for the visible parts. Rejected by the user in favour of one path.

## 5. Decisions the user made (summary; register is authoritative)

**Roles and authority**
- D1 Area → that role; course → `CourseMembership::roleIn` (instructor → chairperson → student); child → parent.
- D5/D6 Self-review is allowed at every step you hold, including final steps and admin sign-off of a section you teach; flagged "self-reviewed" everywhere the request/sign-off is later seen. Supersedes audit-fixes D4 and its line-99 tests.
- D32 The override chain stops skipping the requester: own requests land at the requester's own step. D33 open requests that skipped their requester are moved back once (separately approved data move with rollback record).
- D34 Switcher removal waits for Messages Phase 1 to merge.
- D7/D35 Teaching your own child is allowed; the flag is stored when the grade is entered or the request raised (if the link exists then), plus a live note when a link exists now.
- D17 Never enrolled in and teaching the same section (all write paths); D18 no enrolling in a section your department/college oversees; D19 no chair/dean assignment while enrolled in a current-term section of that unit. Existing pairs listed in an admin report, never changed.
- D9 View-as shows the whole person, read-only, no role state, nothing written for the target.
- D10 Switcher code removed phase by phase; `RoleRank` (UP D12 order dean → chairperson → instructor → institutional admin → student → parent) app-wide; column dropped last as a separately approved step.
- D11 Notifications carry a role chip from a type → role map in code; emails get "[Role]" in the subject; one event to two roles = two notifications.

**Screens**
- D2/D13/D22 Home: identity rail + tall "Needs you" (tier 1 someone waits on you, tier 2 own deadlines within 7 days, tier 3 heads-up; top 7, "See all (n)") + role sections highest first. [Changed 2026-12-01, H1-H14 in open-questions.md: Needs you also takes the instructor's grading and running drafts, the chairperson's and dean's oversight and a student's overdue work (14 days); the duplicate to-do cards are gone; My courses (student), My sections + Announcements (instructor) and a Monitor summary (chairperson, dean) use the freed space.] D3 light "Edit dashboard" (hide/show, move up/down, reset; "Needs you" pinned). D21 glass cards for every role.
- D4/D8/D23 Launcher (as built, confirmed by the user 2026-12-01): "Everyday" (Home, Courses, Grades, Calendar, Schedule, Announcements) + "Your tools" (Approvals, Sign-off, Monitor, Teaching load, Follow-ups, Chairperson review, Reports, one tile per child, Administration) with counts. Messages is not a tile: it keeps its own header button with the unread count. Announcements sits in Everyday so people without "Your tools" can reach it. The group headings show only when a person has both groups. A tile with a count reads the count before its name to screen readers ("2 waiting on you, Approvals"). The dean's Reports tile opens Monitor's College tab (CSVs and print); the administrator's opens institution reports. Admin setup tools live behind Administration with its side menu; shared decision work joins combined pages.
- D24 Account menu: name with roles listed highest first, My profile, Account settings, Help (disabled, UP D23), Sign out; red dot on avatar and My profile (D15: teaching this term and missing consultation hours or office).
- D25/D26 Combined pages: underline tabs (`components/tabs`) only with 2+ blocks; own work first, then oversight in D12 order; opens on first tab, nothing remembered.
- D27 Approvals: table + review dialog; flagged dialogs explain and name the action ("Endorse as self-reviewed").
- D28 Calendar/Schedule: one calendar, role colours, toggle chips (page-only).
- D29 One Monitor page (program or college), Monitor College layout plus week-over-week trends and a Compare bar chart.
- D30 Child page: glass dashboard like the student's, no child switcher.
- D31 Verdicts for every remaining screen, plus new `error-state` and `button` components and status colour tokens.

## 6. Functional requirements

**Identity and authority**
- FR1 `RolesHeld::for(user)` returns the roles a person can act in, in `RoleRank` order, dropping `dean` for a dean with no college assignment who holds another role (today's `usableGroups` rule).
- FR2 `ActingRole` resolves exactly one role for: an area (`/dean/*` → dean, `/chairperson/*` → chairperson, `/parent/*` → parent, `/institution/*` → institutional admin, `/instructor/*` and `/student/*` as today); a course (via `roleIn`); a child (linked parent). A place the person holds no role for resolves to none → refusal as today.
- FR3 Route groups `role:x` allow anyone who holds x (FR1). `RoleFilter`/`RoleAuthorization` no longer read an active role.
- FR4 Every non-Messages `active_role` read in the audit is replaced by FR2 (or by an explicit role argument) with no change in what a single-role person may do.
- FR5 The audit log records the acting role from FR2.
- FR6 Self-review (D5/D6/D32): `OverrideRequestChain` stops skipping the requester; the `requested_by` refusals in `GradeOverrideRequestService` (`decidable`, `actionable`, chair queue filter) and the admin own-section refusal in `GradeSignoffService` become a stored "self-reviewed" flag on the decision; the flag is shown on the request, sign-off lists, audit and reports.
- FR6b One-time move (D33) of open requests that skipped their requester back to the requester's step, recording each row's previous status for rollback; runs only after its own approval.
- FR7 Instructor's child (D7/D35): store the flag on a grade entry or override request when an active parent link + instructor assignment on the same offering exist at that moment; show a separate live note when a link exists now; visible to chairperson, dean and audit; only the parent-instructor is named; oversight roles are not flagged.
- FR8 Enrollment/assignment guards D17-D19 on every write path (manual, CSV/SIS import, invitation, chair/dean assignment), with clear messages; an admin report lists existing conflicting pairs.
- FR9 Impersonation stores no role (`impersonation.previous_role` removed); view-as renders the target's full home, launcher and pages read-only; nothing is written for the target.
- FR10 Notifications show a role chip from a type → role map; a test fails for any notification type without an entry; emails prefix the subject with the role label.

**Navigation and home**
- FR11 One home at `/` for every role mix except system admin: identity rail, "Needs you", role sections (D22). Old role dashboards redirect to `/`.
- FR12 "Needs you" aggregates items from every role held with the D13 tiers, role chip, cap of 7 and "See all (n)"; "You're all caught up" when empty; a blocked role (unassigned dean, portal off, unlinked parent) shows one explanatory item; actions disabled during view-as.
- FR13 "Edit dashboard" (D3): per-person saved layout (additive storage), hide/show and move up/down buttons, reset, "Needs you" pinned; widgets of a newly held role appear in default position; hidden during view-as.
- FR14 Launcher per D23 with counts from the same source as FR12; no "Your tools" group when empty; one tile per linked child.
- FR15 Account menu per D24; red dot per D15; screen-reader label "Account menu, profile incomplete"; no dot during view-as, in a read-only institution, or for the system admin.
- FR16 The institutional admin's setup tools stay in the Administration area with its side menu (D8).

**Combined and redesigned pages**
- FR17 Courses, Grades, Approvals, Sign-off, Follow-ups (two sending roles) use D25/D26 tabs; each tab's actions run in that tab's role (FR2).
- FR18 Approvals and Sign-off show the D27 banner and action names for flagged items.
- FR19 Calendar and Schedule merge every role's events with D28 chips.
- FR20 One Monitor page (D29) for chairperson (program) and dean (college + program picker), with trends; trends come from additive history data (source decided in Stage 3); the first week shows a "No trend yet" state.
- FR21 Child dashboard per D30 for each linked child; parent child course pages keep their tabs.
- FR22 One Announcements page with "New announcement" at every level the person may post.
- FR23 Teaching load page for deans (college) and chairpersons (department).
- FR24 Every redesigned screen specifies loading, empty, error and blocked states using `components/empty-state`, `skeleton` and the new `error-state`.
- FR25 Old role URLs (bookmarks, notification links) redirect to their new place; `POST role/switch` returns 404 after the switcher is removed.

**Removal**
- FR26 Switcher markup, `role-switch.js`, `role/switch` route, `ActiveRoleService`, `active_role()` helper and the session key are removed by the end of the track; the column drop is a final, separately approved phase with a backup note and a `down()` that re-adds it empty.

## 7. Non-functional requirements
- NFR1 Security: no person gains access through role combination; every refusal that held for a single-role person still holds. Phase 1 proves it with an access matrix test (each role × each route group, single- and multi-role).
- NFR2 Data preservation: no account, group, assignment, parent link, preference, request, sign-off or audit row is deleted or rewritten; new data is additive (layout, self-review flag, trend history).
- NFR3 Consistency: chair/dean/parent screens use the shared components and tokens; no new raw hex without a token and dark-mode value.
- NFR4 Accessibility: keyboard and screen-reader paths for edit mode (buttons, not drag), tabs (`aria-current`), chips (pressed state), badges (text labels).
- NFR5 Responsive: every screen works at phone width (responsive rollout conventions); phone tabs on home become "Needs you" + one per role.
- NFR6 Performance: home and launcher counts reuse one aggregation per request; no N+1 per role.
- NFR7 Maintainability: no `active_role`, `ActiveRoleService`, `preferredRole(` or `usableGroups(` outside `RolesHeld`/`ActingRole` after the removal phase (checked by a test, like Messages' `NoActiveRoleInMessagesTest`).

## 8. Acceptance criteria
- AC1 A chairperson who teaches opens department pages and their own course without switching; in their course they act as instructor; on Approvals they act as chairperson.
- AC2 A dean who teaches and is a parent sees one home with dean, instructor and parent items in "Needs you" and sections in rank order.
- AC3 A one-role person of each role sees no tabs, no chips and no "Your tools" group they do not need, and every page they used still works.
- AC4 Self-review: a chairperson endorses their own request, flagged; the dean sees the banner; an admin can sign off a section they teach, flagged.
- AC5 Enrolling an instructor in their own section, enrolling a chair in their department's section, and assigning a chair while enrolled all fail with clear messages; existing pairs appear in the report.
- AC6 View-as shows the target's full home read-only and writes nothing for the target.
- AC7 Notifications carry correct role chips; old links work.
- AC8 No `active_role` code remains (NFR7); after the final phase the column is gone and `down()` restores it.
- AC9 Every redesigned screen matches its approved mockup and has loading, empty, error and blocked states.
- AC10 PHP suite green on :3307 at every phase; Playwright run or recorded NOT RUN.

## 9. Dependencies and coordination
- **Messages track:** removes its own `active_role` reads (its Phase 1). This track's inventory excludes Messages; the switcher-removal phase waits for Messages Phase 1 to merge (D34).
- **User Profile track:** owns `/profile`, settings and the D27 checklist; this track builds the avatar/menu badge on that data (D15/D24) and adopts `RoleRank` app-wide.
- **Audit-fixes spec 2026-10-23:** D4 and line 99 superseded by D6; add a note there.
- **Base branch:** asked before the first branch (Messages and User Profile may be in progress).

## 10. Left to the builder (Stage 3)
Phase split within D16's order; layout storage shape; trend data source; redirect map; notification type map; self-review flag storage; exact widget catalogue per role; test matrix.

## 11. Claude's calls (please check)
- Home phone tabs = "Needs you" + one tab per role; right column stacks and scrolls inside for 3+ roles (D22).
- Parents' child courses live under the child tile, not on Courses (D25).
- Sign-off reuses the D27 banner pattern (D27).
- Cap of 7 items and N = 7 days (D13, approved).
- Flag wording: "You raised this", "Instructor's child (at grading)", live note "Instructor is this student's parent".
- The profile badge phase comes after the User Profile checklist data ships and reads UP's columns and dismissal flag (BC-a).
- Chair/dean oversight of their own child's section is not flagged (BC-b).
- Dean/admin course views keep their area URLs; combined-page URLs decided in Stage 3 (BC-c).
- The same tab rule (D25) applies to every combined page.
