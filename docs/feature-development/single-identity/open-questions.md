# Open questions

## Gate
- Gates 1 → 2 and 2 → 3 approved 2026-11-24. Gate 3 → 4 not given; track on hold until UP and then Messages finish (user, 2026-11-24).

## Coordination
- Messages Phase 1 removes `active_role` from Messages. Which branch this track bases on decides whether those reads are still in the inventory (ask before the first branch).
- **UP coordination (D14, D15):** this track builds the avatar/menu badge on the UP D27 checklist data (hours + office, teaching this term). Tell the User Profile track so its header work does not collide.
- Audit-fixes spec 2026-10-23 D4 is superseded by D6; add a note there when implemented.

## Carried into Stage 2 (design, not product rules)
- Structure of each combined page (D4/D8): Courses, Grades, Calendar, Schedule, Approvals, Sign-off, Reports.
- Per-screen verdicts for every chair, dean and parent screen (D12).
- Launcher tiles for blocked roles (unassigned dean, portal-off/unlinked parent).
- Where the D6 "self-reviewed" and D7 "related to the instructor" flags appear.
- Dashboard widget catalogue per role and edit-mode UI (D3); role sections content (D2).
- Naming of the Administration area vs combined pages (D8).

## Carried into Stage 3 (planning)
- D3 layout storage (additive) and drift rules when roles change.
- Redirect map from old role URLs; `role/switch` 404.
- Notification type → role map and its coverage test (D11).
- In-flight override requests/sign-offs when D6 lands.
- D17/D18/D19 validation on every write path and the existing-pairs report.
- Per-read context rule for each of the ~40 non-Messages reads (D1).
- ~~S1~~ resolved 2026-11-24: yes, folded into D6. Was: audit-fixes spec line 99 tests 'admin can't decide own request; one-admin requester waits'. D6 as worded overrides this too. Asked 2026-11-24.
- **S2 (design history):** chair/dean flat white dashboard cards were a deliberate choice (#179, #236). UP-D11/brief now asks for the student/instructor language. Which card style wins is a Stage 2 design question (mockups).
- ~~S4~~ resolved 2026-11-24 by D25 (own work first, then oversight in D12 order).
- **Stage 3 (D29):** trend source: weekly snapshot table + scheduled job vs derived from existing timestamps; what counts for 'at risk' history; first week has no trend (empty state).

## Builder check (2026-11-24): the user's pile, asked one at a time
- ~~BC1~~ resolved as D32 (route to own step). the override chain never routes a request to its requester today (`OverrideRequestChain::first()` skips the requester among chairs; `afterChair()` sends a dean's own request to the institution; chair queue hides own requests, `GradeOverrideRequestService:326`). Route own requests to the requester's step (D6 fully applies) or keep skipping (D6 applies only where no one else exists)?
- ~~BC2~~ resolved as D33 (move back; separate data-move approval in Stage 3). in-flight requests already skipped upward when D6 lands: leave or move back (rewrites `status`, NFR2)?
- ~~BC3~~ resolved as D34 (phase 5 waits for Messages Phase 1). switcher removal (phase 5) vs Messages: wait for Messages to ship, or leave a shim for Messages' remaining reads?
- ~~BC4~~ resolved as D35 (stored + live note). D7 "Instructor's child" flag: worked out live from current links, or stored at the moment a grade/request is entered?
## Builder check: Claude's calls
- BC-a Profile badge (D15/D24) is sequenced after the UP checklist data ships; it reads UP's columns and dismissal flag, never adds its own.
- BC-b D7 flag is tied to the instructor only; chair/dean oversight of their own child's section is not flagged.
- BC-c Dean/admin course views keep their area URLs (`roleIn` has no dean/admin); combined-page URLs and tab actions decided in Stage 3.

## Stage 4 (build): open decisions for the user
- **[Decided 2026-12-01, see below] R17 (Phase 2, Task 2.4):** the older `CourseRoleConflicts` guard (whole course, any term, ever-chaired) still runs after the new D17-D19 checks. So D19's "past terms do not count" is not honoured where the old rule applies. Relax or retire the old guard? Kept until the user decides.
- **[Decided 2026-12-01, see below] R25 (Phase 3, Task 3.3):** the Courses oversight tabs ship without the at-risk filter (My department, My college), without the program filter on My department, and without tab counts. There is no Institution tab (no institution course-offering list exists). None of these exist today, and at-risk is computed per student across every offering, which is slow on a list page. Schedule them, or accept the deviation?
- **[Decided 2026-12-01, see below] R15 / R20 (Phase 2):** a dean signing off a section they teach gets the self-reviewed mark (D27 pattern "to confirm"). Single-role users now see notification role chips and the `[Label]` email prefix (D11).
- **D33 move:** the tool is built and tested (`runbook-d33-move.md`). It has not been run on any database. It needs the user's approval of a dry run first.
- **[Decided 2026-12-01, see below] R27 (Phase 3, Task 3.5):** the Global Constraints give no copy for two cases, so Claude chose:
  - **next level** (the dean sees a request the chair endorsed as self-reviewed): "<Name> raised this request and endorsed it as self-reviewed." with a "Self-reviewed" row badge;
  - **bulk program sign-off** that includes sections the viewer teaches: "You teach N of these sections. Signing them off is recorded as self-reviewed." with the button "Sign off N as self-reviewed".
  Also, the dean step is always final, so the approved dean-step banner "…shown to the institutional administrator." is true only through the audit log. Keep this copy, or change it?
- **[Decided 2026-12-01, see below] R29 (Phase 3, Task 3.7):** to stop a false "job stopped" alarm for the new weekly `monitor:snapshot`, the existing deploy step `jobs:crontab` now records each job's first-install time in one settings row (`Monitoring.jobsInstalledAt`). That row is additive and idempotent, a failure is non-fatal, and the step sends nothing. Approve it, or prefer another approach?
- **Phase 3 behaviour changes for single-role users, not covered by a decision:**
  - (a) `/monitor` now opens on the current term (before: all terms), so trends show.
  - (b) The combined pages show an empty or blocked state to a signed-in user without the role (before: the role routes answered 403).
  Keep these, or change them?
- **Phase 4 launcher (D23) deviations, Task 4.4:**
  - Messages is not a tile in the launcher, because it keeps its own header button with the unread badge. Should D23 be amended, or should a Messages tile be added?
  - Announcements sits in Everyday, so students and instructors can still reach it without a "Your tools" group.
  - Chairperson review is a tool.
  - The group headings show only when a person has both groups.
  - A tile with a count reads the count before its label ("2 waiting on you Approvals"), as the Grades badge does.
  - There is no Reports tile yet. It arrives with the Reports screen in Task 5.3.
  Keep these choices?
- **Phase 4 home and child-page choices:**
  - R33: a child alert leaves "Needs you" once it is read.
  - R34: the system admin keeps the Administration home. "See all" opens `/needs-you`.
  - Edit dashboard saves one layout per person, covering all their roles (`dashboard_layouts`: the order plus the hidden cards). Cards move only within their own role's section, Reset needs no confirmation, and the college announcements strip cannot be edited.
  - A dean with no college who also holds another role sees no dean section and no "not assigned to a college" notice. A dean with no other role still sees the notice.
  - A parent linked to no child who opens a child's page sees a "not linked" message (before: 404). It shows no child data and looks the same for any id. A linked parent who opens another child's page still gets 404.
  - The child picker on the parent pages is gone. Each child is reached from the home.
- **Phase 4 behaviour change (bug fix), discussion moderation:** pinning, locking and deleting others' posts used to be judged by the person's highest role when the page set no course role. A dean who teaches a course could not moderate its discussion. It is now judged by the role the course page picked, or else the person's role in that course. No one gains moderation on a course they do not teach.
- **Phase 5 choices:**
  - When a page's data fails to load, the page shows its error card with HTTP 200, as every page in the app does today. Only JSON APIs return 500. Uptime monitoring will not see these failures. Changing that is an app-wide change.
  - The dean's Reports tile opens Monitor's College tab, which holds the CSVs and the print view. The administrator's tile opens institution reports. Someone who is both dean and admin gets the dean tile.
  - Every back link to the home says "Back to home". A back link to a child's page says "Back to dashboard".
  - The shared components now use colour tokens (light and dark). Some light-mode greys are slightly darker. The info badge and the default metric card are a faint brand tint. A few solid red and green fills behind white text keep their hex, because the tokens turn light in dark mode.
  - Not done (outside Phase 5's screens): some hover colours with no dark-mode rule, on the admin institution tabs, login, the announcements composer, grade-work and the settings password field.
- **Phase 7 (approved 2026-12-01):** the `user_profiles.active_role` column is dropped by migration 2026-12-04-000006. On a server, run the export first: `php spark profiles:export-active-role` (CSV `user_id,active_role`; the table has no `id`). Follow `runbook-drop-active-role.md`, and never undo with `migrate:rollback`. The CSV goes to `backup.path` when that is set in .env. Nothing has been run on any real database.

## Stage 4 decisions taken by the user (2026-12-01)
1. R17: keep the "ever taught this course" block (shared question bank); drop the ever-chaired and ever-dean past-term blocks (D18/D19 decide, current only).
2. R25: add the program filter (My department), tab counts and an at-risk filter that reads the weekly Monitor snapshot; the Institution tab comes later.
3. R15/R20: keep the dean self-reviewed mark; the role chip and the email [Role] prefix only for people who hold two or more roles.
4. R27: keep both self-review messages; the dean banner (shown before the dean approves their own request) no longer claims it is "shown to the institutional administrator"; it reads "You raised this request. Approving it is the final step; it is recorded as self-reviewed in the audit log."
5. R29: approved as built.
6. Phase 3 single-role changes: keep both.
7. D23 launcher: keep as built; D23 text updated to match.
8. Phase 4 home and child pages: keep all.
9. Phase 5: keep (200 on load errors, Reports tile, Back to home); fix the remaining hover colours that lack a dark-mode rule.
10. Header counts: keep the 60-second cache.
Still separate: the D33 move (runbook-d33-move.md) has not been run and needs the user's approval of a dry run.

## Phase 9 home clean-up: decisions taken by the user (2026-12-01)

Design: `home-cleanup-design.md`. Plan: `implementation-plan-p9-home-cleanup.md`.

- H1 Needs you is the home's only "to act on" list and shows only what is urgent; full lists stay on their own pages.
- H2 Student: Pending tasks card removed; Needs you keeps the 7-day deadlines and a student's overdue work not handed in (for 14 days, a builder's call).
- H3 Student: My courses is the large card, drawn with the Courses page's course card in a compact size.
- H4 Instructor: Grading queue and Needs your attention removed; grading comes into Needs you, one item per assessment.
- H5 Instructor: Unpublished removed; drafts come into Needs you only as one heads-up per running section.
- H6 Instructor: Teaching Load and Class Progress merged into My sections; Announcements takes the freed slot.
- H7 Chairperson: Needs attention removed; overdue grading and quiet courses come into Needs you (heads-up).
- H8 Dean: Needs attention removed; sections holding up sign-off (once sign-off has begun), overdue follow-ups sent, overdue grading and quiet courses by department come into Needs you (heads-up).
- H9 Chairperson and dean: a Monitor summary replaces the snapshot cards; the snapshot counts are its footer.
- H10 Item separators on the chairperson's and dean's cards follow the student/instructor colour.
- H11 Parent child page: Deadlines folded into Needs attention (its 14-day window kept).
- H12 The Apps button (and the phone's More button) carries a dot when any launcher tile has a count.
- H13 Scrolling columns fade at the edge that has more to scroll.
- H14 The profile card's role chips: a colour and an icon per role.

## Phase 10 home polish: decisions taken by the user (2026-12-02)

Design: `home-polish-design.md`. Plan: `implementation-plan-p10-home-polish.md`.

- P1 Instructor My sections shows each section as the Courses page's course card (compact), with a roster line.
- P2 Overdue grading is a sortable column on Monitor (option 1 of 3); the chairperson's and dean's Needs you items open Monitor's sections sorted by it, and "quiet courses" sorted by Inactive.
- P3 Every home card's header links to the card's page; "See all"/"View all" become its text.
- P4 Needs you: design A of 3 (coloured groups with icon and count, urgency pills).
- P5 On the home profile card only the avatar opens anything, as avatars do elsewhere: hover shows the person's profile card, a click their profile; the card itself has no hover or click (user corrections, 2026-12-02: it had first opened the account menu, then the whole card opened the profile). The email shows under the name for everyone except students (user, 2026-12-02).

Calls made by Claude, listed to the user at approval: a section with no progress shows 0%; the roster line ("32 / 40 students", warn when full); the column also in the dean's CSV and print view; Reminders → Calendar, Instructor workload → Teaching load; edit mode keeps arranged cards inert; due pill amber within 24 hours, red when overdue; "Waiting N days" on undated items; group counts count the card's items.
Calls made while building: a stretched link (the Reminders header holds a button); "Your children", the institution overview/plan cards and "Your Recent Actions" keep plain headers (no page); the wait moved from the meta line into the pill; the avatar's accessible name is "Open <name>'s profile", as everywhere.
