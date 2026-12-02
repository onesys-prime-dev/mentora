# Phase 10: home polish (design)

Date: 2026-12-02. Follows Phase 9 (home-cleanup-design.md, H1–H14). Branch: `feat/single-identity-p10-home-polish`, from
`feat/single-identity-p9-home-cleanup`.

## Intent

The user's feedback on the Phase 9 home. Five things, all about the home reading clearly and leading somewhere:

1. Instructor **My sections** looks like the rest of the app: each section is the Courses page's course card.
2. A chairperson who clicks "6 pieces of work overdue for grading" lands on Monitor and finds nothing about it. The
   number must be findable where the link lands.
3. Every home card's **header** is a link to the card's page (the same place "See all" / "View all" goes).
4. **Needs you**: "it's hard to tell what's urgent, groups don't stand out." Redesign picked from mockups: **A**.
5. On the home **profile card**, only the **avatar** behaves like a person's avatar elsewhere: hover shows their profile card, a click opens their profile. The card itself has no hover or click. (Corrected by the user on 2026-12-02: earlier builds made the whole card open the account menu, then the profile.)

## Goals, non-goals, anti-goals

- Goals: the five above; dean gets the same overdue-grading fix (its item has the same dead end).
- Non-goals: new data in Needs you; changing tiers, ranking or what counts; a new Monitor page or mode.
- Anti-goals: hiding anything Needs you lists today (why B and C lost); two links to the same place in one header;
  a header that navigates while the person is rearranging cards in Edit dashboard; losing any data or setting.

## Constraints

- Standing rules from the track: no destructive DB change, never touch mentora_db, no Messages code, UI/UX weighs as
  much as function, tests never skipped, commit per phase, push at the end, no PR.
- No schema change is needed. Overdue grading is computed (UngradedWork), as Needs you computes it.
- Light and dark mode both; phone width with 16px gutters; keyboard and screen-reader parity with today.

## Approaches (chosen in conversation)

**Needs you look** (mockups in `.superpowers/brainstorm/`, not committed):
- A, coloured groups in one list. **Picked.** Nothing hidden; smallest change to a known card.
- B, three counters switching the list. Rejected: a deadline can sit unseen behind a counter.
- C, one hero item and the rest compact, heads-ups folded. Rejected: hides heads-ups; one item dominates.

**Where overdue grading shows:**
- 1, an "Overdue grading" column on Monitor, the item opens Monitor sorted by it. **Picked.**
- 2, a filtered Monitor mode with a banner. Rejected: a mode to clear; plain Monitor still silent about it.
- 3, a fourth figure card. Rejected: a total without the where; needs 1 anyway.

The other three changes have one sensible way each (below), agreed in conversation.

## Design

### 1. My sections as course cards
- `my-sections.php` renders each section with `courses/partials/course-card.php`, `compact => true`,
  `isInstructor => true` (label "Class progress"), in the same grid My courses uses (H3).
- Data mapped from getMySectionsData: course_code, section_code, course_title, schedule, room, offering_id, slug,
  `progress` = completion (null → 0, as the Courses page shows a section with no progress).
- The card gains one optional line, shown only when given: enrolment, "32 / 40 students" (or "32 students" when
  capacity is 0, which is not "full"). Full sections use the warn colour. The Courses page passes nothing, so it is unchanged.
- Empty state unchanged ("You're not teaching a section this term").

### 2. Overdue grading on Monitor
- MonitorCollegeService computes per group (section, program, department) `overdue_grading`: pieces of work handed
  in more than the institution's overdueGradingDays ago and not graded, by UngradedWork (the same definition and
  started-term rule as Needs you and the dean's facts). Totals get it too.
- Monitor's table gets a sortable **Overdue grading** column (after "Grading turnaround"). The CSV export and print
  view include it (they mirror the table).
- Needs you links: chairperson "N pieces of work overdue for grading" → Monitor program tab, compare=course,
  sort=overdue_grading desc. Dean, per department → Monitor college tab for that department, compare=course, same sort.
  "Quiet courses" (both roles) → the same, sorted by `inactive` desc.
- The column's number for the top rows adds up to the item's count (test: they match).

### 3. Clickable card headers
- The header bar becomes one `<a>` around the title, with the existing "See all (n)" / "View all" kept as text plus a
  chevron inside it. Heading semantics kept (`h2` inside the link, or the title text as today where it is a span).
- Focus ring and hover on the whole bar, matching the app's link-card hover (`hover:bg-black/15`).
- Targets: the card's existing "See all"/"View all" href. Cards with no such link today: Reminders → Calendar,
  Instructor workload → Teaching load, parent Needs attention → none (it is already the page). A card with no page
  keeps a plain header.
- In Edit dashboard the header is not a link (rendered as a plain bar), so dragging/moving never navigates.

### 4. Needs you, design A
- Each tier header: icon in a tinted circle, the tier name in the tier colour, a count pill on the right.
  Tier 1 "Waiting on you" danger, tier 2 "Due this week" warn, tier 3 "Heads-up" neutral.
- Items get a 4px left edge in the tier colour. Tier 3 items are lighter (less padding, no shadow, semibold title).
- The due line becomes a pill: red "Overdue · Nov 2" when past, amber when within 24 hours ("Tomorrow 9:00 AM" /
  "Today 3:00 PM"), grey otherwise ("Fri 5:00 PM", "Dec 4"). Tier 1 items with a `since` show a red "Waiting N days".
- Role chips unchanged (multi-role only). Same on the full /needs-you page.
- Colours are tokens, so dark mode follows; colour is never the only cue (icon + words + count).
- Counts in the tier header are the items shown in that tier on this card (on the home, of the top items).

### 5. Profile card
- The card itself is plain: no hover look, no pointer, no click.
- Its avatar is the interactive avatar (`components/avatar` with `interactive`, shared/person-card.js), as on course
  pages: hover or focus shows the profile card, click / Enter / Space / a tap opens the profile in `#person-dialog`.
  Accessible name "Open <name>'s profile".
- The email shows under the name for everyone except students (they show their number and programme).

## Left to the builder
- Exact tier icons (from the existing icon set), pill wording edge cases, and where the Overdue grading column sits
  on phone widths.
- Whether "Tomorrow"/"Today" or the weekday reads better at 23 hours; keep within the rule above.
- Test plan: PHPUnit for the Monitor figure, links and the new card rendering; e2e for the header links, profile card
  menu, axe and responsive.
