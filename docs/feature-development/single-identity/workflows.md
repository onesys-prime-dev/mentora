# Workflows

Draft for approval, Stage 2, 2026-11-24. Each flow names the acting role (D1) at each step.

## W1 Sign in, any role mix
1. Sign in → `/` (one home, D22). No role is chosen or stored.
2. "Needs you" lists waiting items from every role held (D13), each with its role chip.
3. Launcher shows Everyday + Your tools with counts (D23).

## W2 Chairperson who teaches in their own department
1. Home: chairperson section in the rail; instructor section on the right; "Needs you" mixes "2 override requests to endorse" (Chairperson) and "IT 312 midterm to grade" (Instructor).
2. Courses: tabs Teaching | My department (D25). Opening IT 312 → acts as **instructor** (`roleIn`).
3. Raises an override request on IT 312 → acts as instructor. The request routes to the chairperson step, their own (D32).
4. Approvals → My department tab → acts as **chairperson**. Row shows "You raised this"; dialog banner explains; button "Endorse as self-reviewed" (D27). Decision stored with the self-reviewed flag (D6).
5. The dean (or admin) sees the same banner when deciding.

## W3 Dean who teaches and has a child
1. Home: dean section in the rail, instructor and Ana sections on the right; "Needs you" tier 1 "6 sections to sign off" (Dean), tier 2 "Midterm due Thu" (Instructor), tier 3 "Ana missed a quiz" (Parent: Ana).
2. Sign-off → College tab (acts as dean); a section she teaches shows "You teach this section"; signing it is flagged self-reviewed (D6).
3. Ana tile → child glass dashboard (D30), acts as **parent**.
4. Calendar: chips Teaching | College | Ana (D28).

## W4 Instructor whose child is in their section
1. Grading the section: acts as instructor; nothing is blocked.
2. Grades and override requests for that child store "Instructor's child (at grading)" when entered (D35); views also show a live note while the link exists; visible to the chairperson, dean and audit.

## W5 Enrollment and assignment guards (D17-D19)
1. Admin enrols a person who teaches that section → refused: "is already teaching this section".
2. Admin assigns an enrolled student as instructor of the same section → refused: "is enrolled in this section".
3. Enrolling a chairperson in a section of their department (or a dean in their college) → refused.
4. Assigning a chairperson/dean while they are enrolled in a current-term section of that unit → refused: "is enrolled in N current sections of this department".
5. CSV/SIS import rows hitting any rule → row error, others imported (as other row errors today).
6. Admin report lists existing pairs; nothing is changed automatically.

## W6 Institutional admin who teaches
1. Home: Institution section + instructor section; "Needs you" includes approvals/sign-offs for colleges with no dean.
2. Approvals/Sign-off: Institution tab (acts as admin); own section → self-reviewed flag (D6).
3. Setup work: Administration tile → side-menu area (D8). View-as starts there.

## W7 View as (system admin, institutional admin)
1. Start view-as → banner "Viewing as …"; the target's whole home, launcher and pages render (D9).
2. Write buttons disabled; Edit dashboard hidden; Messages 404 as today; no dot on the avatar.
3. Stop → back to own pages. No role was saved for either side.

## W8 Blocked roles
- Dean without a college who also teaches: dean tools absent from the launcher; one "Needs you" item explains "No college assigned yet"; instructor work unaffected.
- Dean with no other role and no college: home shows the explanatory item and an empty state.
- Parent with portal off or no linked child: child tile absent; one explanatory item; other roles unaffected.

## W9 Edit dashboard (D3)
1. "Edit dashboard" → widgets show Hide/Show and Move up/Move down; "Needs you" has neither.
2. Save → stored per person; Reset → automatic default (roles in D12 order).
3. A newly gained role's widgets appear in default position; a lost role's widgets disappear.

## W10 Notifications (D11)
1. Bell lists notifications newest first, each with a role chip ("Dean", "Instructor", "Parent: Ana").
2. Clicking opens the target page directly (no switch); old role links redirect.

## W11 Teacher missing consultation hours (D15/D24)
1. Teaching a section this term with no hours or office → red dot on avatar and on "My profile".
2. Filling both, or dismissing the UP D27 checklist card, clears it.
