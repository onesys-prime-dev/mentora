# Phase 9: home clean-up (design)

Date: 2026-12-01. Branch: `feat/single-identity-p9-home-cleanup` (from `feat/single-identity-p8-decisions`).
Status: approved by the user in conversation (2026-12-01).

## Why

Every role's home repeats itself. "Needs you" (D13, D22) was added on top of each role's older "things to act on"
cards, so the same work shows twice and the two lists can disagree. The user wants one place for "what do I have to
do", and the freed space used for what each role looks at most.

## Goals

1. Needs you is the only "to act on" list on the home. The duplicate cards go.
2. Needs you stays short: only what is urgent or waiting on the person. Full lists stay on their own pages.
3. The freed space goes to the most useful card per role (student My courses, instructor My sections and
   Announcements, chairperson and dean Monitor summary).
4. Polish: light-mode separators, a launcher dot, scroll fades, distinct role chips.

## Non-goals and anti-goals

- No new data, tables or migrations. Saved layouts (`dashboard_layouts`) are not rewritten: removed card keys are
  simply no longer offered (DashboardLayout already ignores keys it does not know; verify and test).
- **Anti-goal:** Needs you never becomes a permanent backlog. An item that never goes away (a draft module written
  ahead) does not belong in it.
- No change to the pages the cards linked to (Grades, Monitor, Courses, Calendar).

## Decisions (user, 2026-12-01)

| # | Decision |
|---|---|
| H1 | Needs you shows only the urgent part. The rest stays on its own page. |
| H2 | Student: Pending tasks card removed. Needs you keeps its 7-day deadlines (incl. overdue, not handed in). |
| H3 | Student: My courses becomes the large card, drawn with a smaller version of the Courses page course card. |
| H4 | Instructor: Grading queue and Needs your attention (at-risk) cards removed; the grading queue comes into Needs you, one item per assessment with work to grade (at-risk is already there). |
| H5 | Instructor: Unpublished does NOT come into Needs you, except one heads-up per running course that still has drafts. The card is removed. |
| H6 | Instructor: Teaching load and Class progress merge into one "My sections" card; Announcements takes the freed slot. |
| H7 | Chairperson: Needs attention card removed; its overdue grading and quiet courses come into Needs you (at-risk and approvals already there). |
| H8 | Dean: Needs attention card removed; its missing rows come into Needs you (sections holding up sign-off, overdue follow-ups sent, overdue grading and quiet courses by department). |
| H9 | Chairperson and dean: a Monitor summary card **replaces** the snapshot card; the snapshot's counts move into its footer. |
| H10 | Chairperson and dean: item separators in light mode use the student/instructor colour (`black/5`), not near-white. |
| H11 | Parent child page: Deadlines folds into Needs attention; Courses takes the freed width. |
| H12 | The Apps launcher button gets a red dot when any tile inside has a badge. |
| H13 | Scrolling columns and lists fade at the top/bottom edge, only on the side that has more to scroll. |
| H14 | The profile card's role chips get a distinct colour and icon per role. |

These change D13/D22's card lists; recorded in `requirements.md` and `open-questions.md` as dated changes.

## Approaches considered

- **A (picked): one branch, four steps, commit each.** 1 Needs you takes over and the duplicates go;
  2 new cards; 3 parent child page; 4 polish. Polish last, because step 2 rebuilds the cards it touches.
- B: polish first as a quick win. Rejected: redone after step 2.
- C: keep the old cards hidden by default instead of removing them. Rejected: the user wants them gone, and hidden
  cards still load their data (`DashboardController` shortcut note).

## The how

### Step 1: Needs you takes over

New items in `NeedsYou` (same `item()` shape, same tiers and ranking):

- **Instructor grading** (tier 1, tool `grades`): from `DashboardService::getGradingQueueData` (the source the
  Grading queue card used), one item per assessment: "Quiz 2: 24 to grade", meta "CS101 A · oldest waiting 9 days",
  `since` = oldest submission, link as the card's row did.
- **Instructor drafts in running courses** (tier 3, tool `courses`): one item per running section with draft
  modules/units: "3 items still unpublished", meta course + section. From `getContentStatusData` narrowed to
  sections whose term has started.
- **Chairperson** overdue grading and quiet courses, both tier 3 (someone else's work; a heads-up, not waiting on
  the chair): one "N pieces of work overdue for grading" item and one "N quiet courses" item over the chaired
  running sections, using the dean's definitions (`UngradedWork::countByOffering` with the institution's
  overdue days; last activity older than its inactive days).
- **Dean**: `signoff_blocked`, overdue follow-ups sent, overdue grading by department and quiet courses by
  department, all tier 3, from `DeanDashboardService::facts()` with `DeanAttentionRules` wording. The home passes
  the dean overview's facts in (as it does `at_risk` today) so nothing is read twice.
- Builder's call (2026-12-01): tier 1 stays "someone waits on you"; the instructor's grading is tier 1, the
  chair's and dean's oversight items are tier 3. The grading source is a new one-query
  `UngradedWork::byAssessment` (same definition as `countByOffering`), not the card's per-section overview build,
  so Needs you's fixed query budget (`NeedsYouTest::testQueriesStayFixedForFourRoles`) holds.

Removed from the home: `upcoming-tasks`, `grading-queue`, `at-risk-students`, `content-status` (student/instructor
`WIDGETS`), `chairperson/needs-attention`, `dean/needs-attention`. Their partials and DashboardService methods stay
if anything else uses them; otherwise the partials are deleted (grep first).

### Step 2: new cards

- **Student My courses**: the large card. Rows of compact course cards reusing `pages/courses/partials/course-card`
  (or a `compact` variant of it, like the parent child page's Courses card), 2–3 across where the width allows.
  Layout: student section order becomes My courses, Announcements, Reminders, Key metrics.
- **Instructor My sections**: one row per section taught this term: code/section, title, enrolled/capacity,
  meeting time, and a completion bar (Class progress' figure for that section). Links to the course.
  Announcements (the existing shared `announcements` partial) takes the freed slot.
- **Monitor summary** (chairperson and dean): the Monitor page's four top figures for the current term (Sections,
  Avg. progress, At risk, Inactive) with their week-on-week change when trends exist (`MonitorCollegeService::
  overview` + `MonitorTrends::cards`, scoped as `MonitorController` does), and a "Open Monitor" link. Footer line:
  the old snapshot counts (departments, programs, instructors, students). Replaces `chairperson/program-snapshot`
  and `dean/college-snapshot`.

### Step 3: parent child page

`pages/parent/dashboard.php`: the right column becomes one "Needs attention" card holding the alerts, then the
deadlines (due within 7 days, as "Due Thu 9:00 AM" rows). Phone tabs: Attention, Courses. Courses widens to fill.

### Step 4: polish

- Separators: chair/dean partials' `border-[#F6F7FA]` / `hover:bg-[#F8FAFF]` become `border-black/5` /
  `hover:bg-white/40` (as the student/instructor cards), dark mode follows the existing token rules.
- Launcher dot: `#app-menu-button` shows the profile-dot style red dot when any launcher tile has `badge > 0`
  (server-side; the tiles' counts are server-side, refreshed per page load / 60 s cache). Its aria-label says so.
- Scroll fades: a CSS mask on `.scroll-area` driven by two classes a small script sets from `scrollTop`
  (`fade-top` / `fade-bottom`), so a column that does not scroll has no fade. Respects reduced motion (no animation).
- Role chips: per-role tint + icon (student, instructor, chairperson, dean, administrator, parent), from tokens, with
  dark-mode pairs; still text-labelled.

## Testing

Per step: feature tests for the new Needs you items (each role, empty and non-empty, own-page links), the removed
cards absent, the new cards' content, saved layouts with removed keys still render; guards stay green
(`NoRawHexInComponentsTest`, `DarkHoverTextTest`). End: PHPUnit per folder, the e2e suite in batches, and a visual
check at phone / 1366 / wide, light and dark.

## Left to the builder

Exact copy of new item titles (follow the existing NeedsYou/DeanAttentionRules wording), card heights, the role
colour pairs (must pass contrast), and whether a now-unused service method is deleted (only when nothing calls it).
