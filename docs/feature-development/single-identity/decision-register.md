# Decision register

Status values: approved, superseded, open. Each entry: decision, rationale, alternatives, reference (question number).

## Inherited decisions (from other tracks, binding unless the user reopens them)
- **UP D9:** the profile never reads `active_role`; lists every role, highest first.
- **UP D10 / D11:** switcher removal and the chair/dean/parent redesign are this track.
- **UP D12:** role order dean → chairperson → instructor → institutional admin → student → parent; a profile-only `RoleRank` constant this track may adopt app-wide.
- **UP D27:** a one-time dashboard nudge for staff missing consultation hours is noted for this track.
- **UP D31:** viewer's highest role picks the visibility row; each part of the subject's profile follows its own role.
- **UP D32:** the Message button reads the active role until switcher removal. Ended early by Messages S2-a (when Messages ships).
- **Messages D4:** the thread picks the hat; Messages reads no active role.
- **Messages D20:** every `active_role` read in Messages is replaced in Messages Phase 1.

## D1: The place picks the role (approved 2026-11-23, Q1, option B)
**Decision:** A person enters every area belonging to any role they hold, but each action runs as exactly one role chosen by context: the area (`/dean/...` acts as dean), the course (`CourseMembership::roleIn`: instructor → chairperson → student), the child (parent only on a linked child's pages). No powers blend across roles. The audit records that one role.
**Rationale:** "which role acted" always has one answer, so grading, sign-offs, approvals and audit stay safe; matches Messages D4 ("the thread picks the hat").
**Alternatives:** A union of all roles (powers blend, audit can't tell the role); C union plus explicit conflict rules (only listed cases protected).
**Follow-ups:** per-read context rules in the Stage 3 inventory; conflict cases (chair teaching in own department, instructor-parent of own student, student-TA, admin-instructor, unassigned dean) still to settle.

## D2: Home = "Needs you" list, then role sections highest first (approved 2026-11-23, Q2, option D)
**Decision:** `/` shows one urgency-ordered "Needs you" list across every role held, each item labelled with its role, then short per-role sections in D12 order linking to each role's full pages. A one-role person sees just their own list and section.
**Rationale:** answers "what do I do now" without choosing a role; least effort for the user.
**Alternatives:** A stacked sections only; B highest-role dashboard + "Also" strip; C tabs per role (a switcher in disguise).
**Follow-ups:** user asked (same message) for a review of iOS-style widget management on top of D, asked as Q2b; urgency ordering rules; where the institutional-admin home fits.

## D3: Light dashboard edit mode (approved 2026-11-23, Q2b, option B)
**Decision:** An "Edit dashboard" link reveals hide/show and move up/down for widgets from a role-filtered catalogue (built on `DashboardService::widgetsByRole`), plus "Reset to default". "Needs you" is pinned and cannot be hidden. The default layout is automatic (roles in D12 order); no hand-made templates. A new role's widgets appear in default position. The layout is a per-person saved setting, never a role choice. Keyboard/screen-reader friendly buttons, no drag-only interaction.
**Rationale:** lazy default for most, control for the few; avoids template explosion across role combinations and phone/accessibility costs of a grid.
**Alternatives:** A none; C templates + edit; D full iOS (gallery, sizes, grid drag).
**Follow-ups:** storage shape (additive), drift rules when roles change, which widgets exist per role after the redesign.

## D4: Navigation by task, not by role (approved 2026-11-23, Q3, option B)
**Decision:** One Apps launcher with one tile per task (Courses, Grades, Calendar, Schedule, Messages) plus tiles for single-role tools (Approvals, Sign-off, Monitor college, Teaching load, Follow-ups, My children, ...). No role headings. Shared pages combine every role held, blocks in D12 order (e.g. Courses: Teaching, My department, My college); Calendar is one calendar with role filters. Each block/row acts in its own role (D1 holds). Old role URLs redirect.
**Rationale:** the person never has to think "which role am I"; no duplicate tiles; the redesign reworks these pages anyway.
**Alternatives:** A launcher grouped by role (duplicates); C hybrid (only Calendar/Schedule/Messages merged).
**Follow-ups:** institutional-admin side menu and an admin who teaches; blocked-role tiles (unassigned dean, portal-off parent); combined Grades design; redirect map; phone launcher.

## D5: Self-review allowed, flagged (approved 2026-11-23, Q4, option B)
**Decision:** When a person's own work reaches a review step they hold (a chairperson's own override request at the chair step, a dean's own at the dean step or dean sign-off), they may decide it. The action is marked "self-reviewed" in the audit and shown to the next level. The existing "never decide a request you raised" check (`requested_by`) is affected; exact scope pending Q4b.
**Rationale:** nothing stalls; fits small institutions where one person holds several roles.
**Alternatives:** A step moves up a level, never self-review; C named alternate reviewer.
**Conflict flagged (Q4b):** audit-fixes spec 2026-10-23 D4 says an institutional admin may not sign off a section they teach (`GradeSignoffService:178`); its D3 already lets a dean sign their own section. Also `decidable()`/`actionable()` refuse a decider who is the requester.

## D6: Self-review reaches every step (approved 2026-11-23, Q4b, option A)
**Decision:** D5 applies to every review step the person holds, including the final one: chairperson endorsement, the dean's decision, the admin's final decision, and admin sign-off of a section they teach. Each such action is flagged "self-reviewed" in the audit and shown wherever the request or sign-off is later viewed. The `requested_by` refusal in `GradeOverrideRequestService::decidable()`/`actionable()` is replaced by the flag.
**Supersedes:** audit-fixes spec 2026-10-23 **D4** (admin may not sign off a section they teach), with the user's explicit choice. Audit-fixes D3 (dean signs own section) is unchanged and now consistent.
**Rationale:** one rule, nothing stalls, works for one-person institutions.
**Alternatives:** B chair/dean steps only, admin keeps its rule; C middle steps only, final step always someone else.
**Confirmed 2026-11-24 (Stage 2 S1):** also covers an institutional admin deciding their own override request at the final step; audit-fixes spec line 99 ("admin can't decide own request"; "one-admin requester waits") is superseded too. Those tests are rewritten to expect the flag.
**Follow-ups:** where the flag is shown (request views, sign-off lists, audit, reports); `docs/superpowers/specs/2026-10-23-audit-fixes-design.md` gets a "superseded by single-identity D6" note (its D4 and line 99) when implemented.

## D7: Teaching your own child is allowed, flagged (approved 2026-11-23, Q5, option B)
**Decision:** An instructor whose linked child is enrolled in a section they teach acts fully as instructor. That child's grades and override requests in that section carry a "related to the instructor" flag visible to the chairperson, dean and audit. Detection: active parent–student link + instructor assignment on the same offering.
**Rationale:** same "allowed, but visible" principle as D5/D6.
**Alternatives:** A no rule; C instructor cannot grade own child, routed to a co-instructor or chair.
**Follow-ups:** link added mid-term; several instructors; chair/dean oversight of own child (likely no flag); flag placement in grade views.

## D8: Institutional admin split by kind of work (approved 2026-11-23, Q6, option C)
**Decision:** Tasks the admin shares with deans/chairpersons (Approvals, Sign-off, Reports, Courses) join D4's combined task pages as an "Institution" block, after Dean and Chairperson blocks. Setup tools (Structure, Terms, Offerings, Sections, People, Roles, Settings, Subscription, Integrations, Audit, Data export) sit behind one "Administration" tile that keeps the side menu. Admin urgent items feed "Needs you". An admin-only home = "Needs you" + an "Institution" section.
**Rationale:** no duplicate decision pages, short launcher, side menu kept for long setup sessions; D4's principle applied to the admin.
**Alternatives:** A fully merged (16 tiles, no side menu); B separate workspace behind one tile (duplicate Approvals/Sign-off for dean-admins).
**Follow-ups:** naming of the two places; merged Approvals/Sign-off design; no-institution admin page; view-as entry point stays in Administration.

## D9: View as the whole person (approved 2026-11-23, Q7, option A)
**Decision:** "View as" (system admin and institutional admin) shows exactly what the target sees: their "Needs you", every role section, launcher, combined pages and their own D3 layout. Read-only as today; "Edit dashboard" hidden; write actions disabled. Impersonation holds no role state (`impersonation.previous_role` goes). Nothing is written for the target.
**Rationale:** true picture for support; no role logic in impersonation; removes the write-to-target bug.
**Alternatives:** B view as one chosen role (an admin-only switcher); C whole person + a session display filter.
**Follow-ups:** none beyond Messages keeping its 404 during view-as.

## D10: Switcher code removed across phases, column dropped last (approved 2026-11-23, Q8, option C)
**Decision:** The switcher UI, `role-switch.js`, `POST role/switch` (404 after removal), `ActiveRoleService`, the `active_role()` helper, the `active_role` session key and `impersonation.previous_role` are removed phase by phase. UP D12 `RoleRank` becomes the single app-wide ranking (replaces `preferredRole`). The unassigned-dean rule (`usableGroups`) moves to a small "roles held" service. Dropping `user_profiles.active_role` is the **final phase**, a separately approved destructive step with a backup note and `down()` re-adding the column empty. Old tests that set the active role are rewritten to rely on the place (D1), not deleted.
**Rationale:** ends with no trace while every earlier phase stays safely reversible.
**Alternatives:** A keep the column unused; B drop the column in the same change.

## D11: Notifications carry a role label (approved 2026-11-23, Q9, option B)
**Decision:** Each notification shows a role chip ("Dean", "Instructor", "Parent: <child>") using the same labels as "Needs you". The label comes from a type → role map in code (no schema change; existing rows labelled too); a test fails for any type without an entry; genuinely ambiguous types use link/context or show no chip. Emails carry the label in the subject ("[Dean] ..."). One event reaching two of a person's roles stays as two notifications, each with its own chip. Old role links work via D4 redirects.
**Rationale:** removes ambiguity cheaply, no migration, consistent with "Needs you".
**Alternatives:** A plain list; C bell grouped by role.

## D12: Rethink every chair, dean and parent screen (approved 2026-11-23, Q10, option B)
**Decision:** In Stage 2 every chairperson, dean and parent screen gets a verdict (keep, redesign, merge into a combined page, retire) based on what that role needs first; survivors are designed in the student/instructor language (`layouts/app`, `components/*`, `app.css` tokens) with 2-3 mockups per major screen. Screens judged "keep" get a restyle only. Every screen specifies empty, loading, error and blocked states, phone layout (responsive rollout conventions), and printable reports keep a print stylesheet.
**Rationale:** honours "rethink the experience"; catches screens to merge or retire.
**Alternatives:** A restyle only; C rethink daily screens, restyle the rest.

## D13: "Needs you" tiers by consequence, then date (approved 2026-11-23, Q11, option B)
**Decision:** Tier 1 someone is waiting on you (approvals, endorsements, sign-offs, follow-up replies, self-review steps); tier 2 own deadlines within 7 days; tier 3 heads-up (at-risk students, child alerts, nudges). Within a tier: deadline, then age. Show top 7, then "See all (n)". Empty: "You're all caught up". Acted-on items disappear. A blocked role (unassigned dean, portal off) shows one explanatory item. Actions disabled during view-as.
**Rationale:** unblocking others is where institutions stall; predictable; role shown by chip, not used as sort key.
**Alternatives:** A soonest deadline only; C role order then date.

## D14: No dashboard nudge; a badge on the account menu instead (approved 2026-11-24, Q12, option C + user addition)
**Decision:** No consultation-hours item in "Needs you". The UP D27 profile checklist is the one place for missing profile fields. User addition: a notification badge on the header profile/avatar button that opens the account menu, and a badge on the profile item inside that menu. Trigger and scope pending Q12b.
**Rationale:** one place for profile completeness; the badge carries it to people who never visit `/profile`.
**Alternatives:** A tier-3 "Needs you" item until filled or dismissed; B comes back each term.
**Cross-track:** amends the noted follow-up of UP D27 ("dashboard nudge"); touches the header avatar/account menu (UP D18, D29 C1). Recorded in `open-questions.md` for the User Profile track.

## D15: The badge is for hours and office, for people teaching this term (approved 2026-11-24, Q12b, option B)
**Decision:** A plain dot on the header avatar and a marker on "My profile" in the account menu show only when the person teaches a section this term and is missing consultation hours or office. Other D27 checklist items stay on `/profile` only. Dismissing the D27 card or filling both fields clears it. Avatar button label adds "profile incomplete" for screen readers. No badge during view-as, in a read-only institution, or for the system admin. Built by this track (header change) on the UP checklist's data.
**Rationale:** a badge only for what affects others (students finding staff).
**Alternatives:** A any open checklist item for all roles; C A with a per-session quieter dot.

## D16: Roll out in place, foundations first, no flag (approved 2026-11-24, Q13, option A)
**Decision:** One code path throughout. Phase order: (1) gate = "holds the role" + D1 context rules replace the service reads, switcher visible but no longer gating; (2) combined pages replace per-role pages with redirects; (3) new home and launcher; (4) redesigned screens; (5) switcher removed; (6) column dropped (D10, separately approved). Each phase is a normal release; rollback = revert that phase's branch. Phase 1 must prove no single-role person gains or loses access.
**Rationale:** single path for authorization changes; each phase small enough to revert; matches Messages.
**Alternatives:** B per-institution flag for everything; C flag only for the visible parts.
**Follow-ups:** in-flight override requests and sign-offs when D6 lands; cached old JS; bookmarks across phases. Exact phase split is Stage 3's.

## D17: Never enrolled in and teaching the same section (approved 2026-11-24, Q14, option A)
**Decision:** Enrollment and instructor assignment refuse a person who already holds the other side of the same section, on every write path (manual, CSV/SIS import, invitation), with a clear message. Existing pairs are listed in an admin report, not changed.
**Rationale:** the only case D1 cannot answer sensibly; blocks self-grading and classmate exposure at the source.
**Alternatives:** B allow, instructor wins, own grade locked; C allow, flagged.
**Follow-up:** chairperson enrolled in a course of their own department asked as Q14b.

## D18: No enrolling in a section you oversee (approved 2026-11-24, Q14b, option B)
**Decision:** Enrollment refuses a person who chairs the section's department or is dean of its college, on every write path, with a clear message. Existing cases are listed in the D17 admin report, not changed. `roleIn()` keeps its order (no student-first exception needed).
**Rationale:** cleanest model; no exception routing.
**Alternatives:** A student wins in that section, oversight moves up; C oversight wins, flagged.
**Follow-up:** the reverse direction (assigning a chair/dean to a unit where they are currently enrolled) asked as Q14c.

## D19: D18 also refuses the reverse (approved 2026-11-24, Q14c, option A)
**Decision:** Chairperson or dean assignment is refused while the person is enrolled in a current-term section of that department or college ("is enrolled in N current sections of this department"). Past terms do not count.
**Rationale:** the rule holds both ways, like D17.
**Alternatives:** B allow and report for the admin to resolve; C only new enrollments refused.

## Facts settled by the audit (no decision needed)
- One institution per account (unique `institution_users.user_id`); "people in more than one institution" does not arise.
- System admins belong to no institution and hold no institution roles; their layout and `group:admin` gate are unchanged.
- Read-only institutions: `ReadOnlyFilter` never reads the active role; behaviour unchanged.
- Chairperson and dean are mutually exclusive (existing rule).
- Messages removes its own `active_role` reads (Messages D4, D20).

## D20: Build approach: one central resolver, acting role passed explicitly (approved 2026-11-24, Stage 2 S3, option A)
**Decision:** A `RolesHeld` service (roles held, D12 `RoleRank`, unassigned-dean rule) and an `ActingRole` resolver per kind of place (area, course via `roleIn`, child via parent link). `role:x` route groups become "holds x". Services take the acting role as an argument (as `RolePermissions::allows(..., $asRole)` already does). The audit takes the role from the same resolver. Conflict rules D5-D7, D17-D19 live alongside it.
**Rationale:** one place decides; testable without HTTP; works for combined pages with several roles in one request and for background jobs.
**Alternatives:** B inline per-read checks (drift); C request-scoped `acting_role()` from the route (fails combined pages and jobs, hidden global state).

## D21: Glass cards for every role's dashboard (approved 2026-11-24, Stage 2 mockup 1 `card-style.html`, option A)
**Decision:** Chairperson, dean and parent dashboard widgets use the student/instructor glass card exactly as it is (`bg-white/20 backdrop-blur-xl border-white/30 shadow-xl rounded-3xl`, `bg-black/10` header band, `font-display` title). The flat white cards from #179/#236 are retired.
**Alternatives:** B glass frame with solid white rows; C flat white for everyone.

## D22: Home layout = identity rail, tall "Needs you", role sections around it (approved 2026-11-24, Stage 2 mockup 2 `home.html`, option A)
**Decision:** Keep the student/instructor 12-column grid: profile card (listing every role held) and the top role's section in the left rail; "Needs you" as the tall centre column (top 7, "See all (n)"); remaining role sections in the right column(s), highest role first (left rail, then right). "Edit dashboard" and search sit in the top row with the term heading.
**Claude's proposals to confirm in the design doc:** for 3+ roles the right column stacks sections and scrolls inside itself (as today's cards do) rather than shrinking; below `lg` the phone tabs become "Needs you" + one tab per role.
**Alternatives:** B "Needs you" band on top, one row per role; C wide "Needs you", one compact card per role.

## D23: Launcher = "Everyday" + "Your tools", with counts (approved 2026-11-24, Stage 2 mockup 3 `launcher.html`, option B)
**Decision:** Two groups by frequency, not role: Everyday (Home, Courses, Grades, Calendar, Schedule, Messages) and Your tools (Approvals, Sign-off, Monitor college/program, Teaching load, Follow-ups, one tile per linked child, Administration). Tools with waiting work show a count, from the same source as "Needs you". A person with only everyday tiles sees no "Your tools" group.
**Alternatives:** A one grid in fixed order.

## D24: Account menu without the switcher; badge is a red dot only (approved 2026-11-24, mockup 3, user correction)
**Decision:** Account menu: name, roles under it highest first (D12), My profile, Account settings, Help, Sign out; no role switcher. The D15 badge is a **red dot** on the avatar and on "My profile", with no text such as "Add hours". Screen-reader label "Account menu, profile incomplete" stays.
**Amends:** D15's "plain dot" (now red, matching notification badges).

## D25: Combined pages use tabs, only when there are two or more blocks (approved 2026-11-24, Stage 2 mockup 4 `courses-v2.html`, option A + user rule)
**Decision:** A combined page (Courses first) shows one tab per block (`components/tabs`, real links), your own courses (teaching/enrolled) first, then oversight in D12 order. **Tabs appear only when the person has two or more blocks**; a single-role person gets the plain page with no tab bar. The page always opens on the first tab; nothing is remembered between visits. Blocks reuse the existing course card (`courses/partials/course-card.php`). Parents' child courses live under the child tile, not here.
**Resolves S4:** D4's example order ("Teaching, My department, My college") stands as "own work first, then oversight in D12 order".
**Claude's proposal to confirm:** the same tab rule applies to every combined page (Grades, Approvals, Sign-off, Reports); Calendar/Schedule use role filters instead (D4).
**Alternatives:** B one page, own first then oversight; C one page, strict D12 order.

## D26: One tab look: underline tabs (approved 2026-11-24, Stage 2 mockups 5 `tab-style.html` / `tab-style-v2.html`, option B)
**Decision:** Every combined page uses `components/tabs` (underline, real links) for its role blocks; term/program pickers go in a row under the tabs; lists inside a tab (e.g. Sections, At risk) stay as the lighter pills. Instructor and chairperson Grades move from the brand-tint pill bar to this. D25's rule holds: no tab bar with only one block (its name stands in, as Grades does today).
**Alternatives:** A brand-tint pill bar; C segmented control + toolbar; D tabs in the page head with counts; E glass folder tabs on the wallpaper.

## D27: Approvals keep table + dialog; flagged dialogs say it plainly (approved 2026-11-24, Stage 2 mockup 6 `approvals.html`, option C)
**Decision:** Combined Approvals uses the current dean layout (data-table, review dialog) for every deciding role, with D26 tabs per deciding block. A flagged row shows its badge ("You raised this", "Instructor's child"); its dialog opens with a banner explaining what is recorded ("You raised this request. Endorsing it is recorded as self-reviewed and shown to the dean.") and the button names the action ("Endorse as self-reviewed"). The next level sees the same banner on the request.
**Claude's proposal to confirm:** Sign-off uses the same pattern for a section you teach ("Sign off as self-reviewed").
**Alternatives:** A badges only; B queue + detail split view.

## D28: Calendar role filter = toggle chips (approved 2026-11-24, Stage 2 mockup 7 `calendar.html`, option A)
**Decision:** One calendar; events coloured per role (teaching, department/college, each child); a row of toggle chips above the calendar shows/hides each role's events and doubles as the legend. No chips for a one-role person. The filter is page-only display state, never saved as a role. Schedule (weekly timetable) uses the same chips.
**Alternatives:** B side panel with layers + upcoming; C merged with labels and a Show menu.

## D29: One Monitor page with trends (approved 2026-11-24, Stage 2 mockup 8 `monitor.html`, option C)
**Decision:** Monitor Program (chairperson) and Monitor College (dean) merge into one "Monitor" page that adapts its scope (program for a chairperson; college with a program picker for a dean). Layout = Monitor College's (page-head, pickers, four metric-cards, Compare, At-risk students, Recent activity) **plus trends**: metric cards show week-over-week change and a small trend line; Compare becomes a bar chart with the table one click away.
**Consequence:** trends need history the app does not keep today. Additive data only (e.g. a weekly snapshot table filled by a scheduled job), or derive from existing timestamps where possible. Exact source is a Stage 3 item; no existing data is changed.
**Alternatives:** A Monitor College's layout without trends; B glass dashboard of the unit.

## D30: A child's page is a glass dashboard (approved 2026-11-24, Stage 2 mockup 9 `child.html`, option A)
**Decision:** Each child tile opens a dashboard built like the student dashboard (D21 glass, D22 grid): the child's card with average, Courses (shared course card showing the child's standing: "So far 72%" + tag, instead of class progress), Needs attention, Deadlines; "View calendar" in the top row. No child switcher (one tile per child, D23). Long lists scroll inside their card.
**Alternatives:** B child page with tabs; C one calm scroll in a white panel.

## D31: Screen verdicts approved (approved 2026-11-24, Stage 2 verdict pass)
**Decision:** Replace: dean dashboard, chair dashboard partials (→ home sections, D21/D22); dean no-assignment, parent portal-off/not-linked (→ blocked-role states, D13); parent dashboard/child (→ D30); admin home (→ Institution section on home, D8). Merge: dean + chair courses (→ Courses, D25); dean/chair/admin approvals (→ Approvals, D27); dean/admin sign-off (→ Sign-off, D26 tabs + D27 banner); all Grades branches (→ Grades, D26; a tab per child for parents); Monitor College + Program (→ Monitor, D29); Calendar (→ D28); dean college announcements + shared announcements (→ one Announcements page; "New announcement" posts at each level the person may). Redesign: Schedule (chips, `<h1>`, panel, phone layout, error state). Keep (restyle): reports export/print (behind a Reports tile, print stylesheet kept), Follow-ups (D25 tabs only with two sending roles), Teaching load (+ error state; chairperson gets it scoped to their department), Chairperson review (pending reviews also feed "Needs you" tier 1), parent child course pages and read-only course view (head restyle). Retire: parent profile (UP D23 redirect).
**Shared pieces:** new `error-state` component (replaces ~14 copies), `button` component (replaces ~10 hand-written classes), status colour tokens in `app.css` (with dark-mode values).
**Consistency:** account menu "Help" stays visible but disabled "Coming soon" (UP D23).

## D32: Own requests route to the requester's own step (approved 2026-11-24, builder check BC1, option A)
**Decision:** The override chain stops skipping the requester: `OverrideRequestChain::first()` no longer removes the requester from the chairs, `afterChair()` sends a dean's own request to the dean, and the chairperson queue shows the chair's own requests (`GradeOverrideRequestService:326`). The request lands at the requester's own step with the D27 banner and "as self-reviewed" action. D6 applies as written: a dean may raise and finally approve their own change; a sole chairperson endorses their own requests; all flagged.
**Rationale:** D6 exactly as decided; fastest path.
**Alternatives:** B keep skipping, self-review only when no other eligible decider exists.
**Plan impact:** chain routing and its tests change in the phase that lands D6; security matrix covers requester-at-own-step cases.

## D33: Open requests move back to the requester's step (approved 2026-11-24, builder check BC2, option B)
**Decision:** When D32 lands, a one-time data move puts every open override request that skipped its requester back at the requester's own step. Decided requests are untouched; requests sent back for changes follow D32 when resubmitted.
**Data rule:** this rewrites `status` on existing rows, so Stage 3 must give a written plan (which rows, before/after status, a record of each row's previous status for rollback, reviewer notification) and it needs the user's separate explicit approval before it runs. No row is deleted.
**Alternatives:** A leave open requests on their current path.

## D34: Switcher removal waits for Messages Phase 1 (approved 2026-11-24, builder check BC3, option A)
**Decision:** Phases 1-4 proceed independently. The switcher-removal phase (D16 step 5) starts only after Messages Phase 1 (which removes Messages' `active_role` reads) is merged; the plan states this gate. No shim; this track never edits Messages code.
**Alternatives:** B a Messages-only shim; C this track removes Messages' reads.

## D35: "Instructor's child" stored at action time, plus a live note (approved 2026-11-24, builder check BC4, option C)
**Decision:** When a grade is entered or an override request raised, the flag is stored on that action if an active parent link exists then (additive storage). Views also show a separate live note "Instructor is this student's parent" when a link exists now, so a late link is still visible. Wording keeps the two apart: stored badge "Instructor's child (at grading)", live note as above. Several instructors: the flag names only the parent-instructor. Chair/dean oversight of their own child's section: not flagged (Claude's call BC-b). Stored flags survive link removal.
**Alternatives:** A worked out live only; B stored only.
