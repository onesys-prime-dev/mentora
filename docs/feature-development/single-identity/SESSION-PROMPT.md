single identity, no role switcher

# End-to-End Feature Development Orchestration: Single Identity + Role Screen Redesign

I want to remove the **role switcher** from the application. Today a person with more than one role (for example a chairperson who also teaches, or an instructor who is also a parent) has to switch an "active role" to see the other side of their work. The app reads `active_role` in about 52 files and 105 places, so permissions and screens change with the switch.

I doubt the switcher has a future. It adds an extra step and more UI to learn, and I want the experience basic and lazy. It also causes problems: for example, Messages checks only the active role. My direction is one identity per person, with every role they hold working at once, always ordered highest role first. I'm open to discarding the switcher completely and leaving no trace of it.

This track also includes redesigning the **chairperson, dean and parent screens** (dashboards and other pages) so they follow the same design language as the student and instructor screens.

I do not want to simply hide the switcher or patch around it. I want to restart discovery, reassess the requirements, rethink the experience and implement a complete, cohesive and maintainable result. If discovery shows the change is small, that's fine, but I still want every stage below.

This track was split out of the User Profile redevelopment. Read these before anything else:

- `docs/feature-development/user-profile/decision-register.md`, especially:
  - **D9:** the profile ignores the active role and lists roles highest first.
  - **D10:** switcher removal is this track.
  - **D11:** the chair, dean and parent redesign joins this track.
  - **D12:** role order dean → chairperson → instructor → institutional admin → student → parent, as a profile-only `RoleRank` constant this track may adopt app-wide.
  - **D27:** a staff consultation-hours dashboard nudge is noted for this track.
  - **D31:** the multi-role visibility rule.
  - **D32:** the Message button reads the active role as the one exception until this track.
- The separate **institution-wide Messages** track (`docs/feature-development/messages-institution-wide/`). Coordinate with it on how Messages stops depending on the active role.
- The existing design language: the student and instructor dashboards, `layouts/app`, `app/Views/components/*`, and the tokens in `resources/css/app.css`.

Your responsibility is to orchestrate the entire lifecycle, from product discovery to implementation, using the appropriate Superpowers skills, specialized skills and subagents. Act as the primary orchestrator, product analyst, software architect, UX designer and development coordinator. I will make all product, architectural, design and implementation decisions. Do not make significant assumptions or finalize decisions on my behalf.

## Stage 1: Requirements Discovery (Grill-Me)

Start by invoking the `grill-me` skill. If it is unavailable, use `mattpocock-skills:grilling`, but ask exactly **one question per message**, never a batched round. Thoroughly investigate how the app should work when a person holds several roles at once with no switcher, and how the chair, dean and parent screens should look and behave. Treat this as a fresh initiative. Do not assume the current behaviour is the desired one.

Ask me **one question at a time**. With each question, give:

- thoughtful suggestions and alternative approaches;
- the advantages, disadvantages and trade-offs of each;
- the edge cases;
- your recommendation.

Make the alternatives strong enough that choosing between them is genuinely hard.

Explore how roles combine:

- which roles combine in practice;
- how navigation, the home dashboard and the sidebar present several roles at once;
- what "highest role first" means on each screen;
- how permissions combine (any-role vs per-context);
- conflicts, such as a parent who is also an instructor of their own child;
- how notifications, Messages, grading, sign-offs, approvals and audit decide which role acted.

Explore the edges:

- impersonation and "view as";
- the system admin;
- read-only institutions;
- people in more than one institution;
- what happens to saved preferences and sessions that hold an active role;
- whether any trace of the switcher, `ActiveRoleService` or `active_role` should remain.

Explore the redesign:

- the chairperson, dean and parent dashboards and every other screen they use;
- how each follows the student/instructor design language;
- what each role needs first;
- empty, loading and error states;
- responsive layouts;
- the staff consultation-hours nudge.

Do not rush this stage. Keep asking until the rules, workflows, permissions and expected behaviour are established. Record decisions as they are made and keep a list of open questions. Never silently assume an answer or overwrite an approved decision.

## Stage 2: Requirements Consolidation and Design (Superpowers Brainstorming)

After discovery, invoke `superpowers:brainstorming` to consolidate and refine the feature.

In this stage:

- Review all decisions.
- Identify inconsistencies, including with the User Profile and institution-wide Messages decisions, and resolve ambiguities with me.
- Define functional and non-functional requirements.
- Set acceptance criteria.
- Identify dependencies.
- Finalize the scope.

Produce UI/UX mockups covering every major interface and workflow for every affected role: the combined multi-role navigation and dashboards, and the chairperson, dean and parent screens. **For each major screen, show me two or three distinct mockup options and let me choose**, using the visual companion in the browser.

Evaluate the existing design system, layout conventions, component patterns and architecture before proposing designs. Use the `frontend-design` skill where appropriate.

This reworks existing behaviour. Distinguish what should be retained, redesigned, replaced or removed. Do not assume existing behaviour is correct because it exists.

Do not proceed until I have reviewed and approved the requirements and designs.

## Stage 3: Implementation Planning (Superpowers Writing Plans)

Once approved, invoke `superpowers:writing-plans` to create detailed implementation plans divided into logical, manageable and independently verifiable phases.

Each phase must specify:

- objectives and tasks;
- affected modules and files;
- database changes;
- backend and frontend work;
- dependencies;
- authorization rules;
- data preservation;
- the testing strategy;
- acceptance criteria;
- deliverables.

Include a full inventory of every `active_role` read, the switcher UI, `ActiveRoleService`, the related filters and session handling, and every chair, dean and parent screen. Mark each item reuse, refactor, replace or retire.

Because this change cuts across the whole app, plan it so that:

- each phase leaves the app working for every role;
- the plan states how to roll back each phase.

**Important:** removing the switcher does not mean deleting accounts, role assignments (chairperson, dean, instructor assignments, parent-student links), preferences or any other data. Protect all existing data. Any destructive change, schema replacement or data migration must be planned, justified and approved by me.

Present the complete plans for my approval before development.

## Stage 4: Implementation (Superpowers Subagent-Driven Development + TDD)

After approval, develop with `superpowers:subagent-driven-development` and `superpowers:test-driven-development`.

Work strictly from the approved plans, one phase at a time. Delegate independent tasks to subagents, review their output, and follow the project's architecture, conventions, security requirements and design system.

Write tests before the functionality. A phase is complete only when:

- its tests pass locally;
- regression testing is done;
- every acceptance criterion is met.

Pay particular attention to:

- authorization, so that no role gains access it should not have once roles combine;
- privilege escalation;
- ownership;
- impersonation;
- multi-role people;
- a consistent design language across every role's screens.

Use `frontend-design` for frontend work when it helps.

Never skip failing tests, ignore unresolved issues, or proceed to another phase prematurely.

### Phase Completion and Git Workflow

After completing each implementation phase:

1. Run and verify all required tests locally.
2. Perform code review and validate the phase against its acceptance criteria.
3. Verify that existing users, role assignments, relationships and unrelated functionality remain intact for every role.
4. Provide a summary of implemented functionality and modified components.
5. Report the tests executed and their results.
6. Identify any remaining limitations or considerations.
7. Provide a descriptive Git commit message for the completed phase.
8. Stop all development and wait for my explicit confirmation.

I will commit the changes myself. Do not create commits automatically.

Before creating the first branch, ask me which branch to base it on. The User Profile and institution-wide Messages tracks may be in progress.

Only proceed when I explicitly respond with **`done committing`**. After receiving confirmation, check out a new branch based on the previous phase's committed branch and begin the next phase.

Repeat until every phase is completed, tested, reviewed and committed. Then provide a comprehensive implementation summary. I will create and submit the final pull request to `main` through GitHub.

## Stage 5: Persistent Orchestration, Resume Capability, and Failure Recovery

This orchestration must survive interruptions, session closures, context limits and usage limits. Do not rely only on conversation history.

Create and maintain a persistent workspace in `docs/feature-development/single-identity/` containing:

- `ORCHESTRATION.md`: lifecycle, stage definitions, transition rules, approval gates.
- `progress.md`: current stage, phase, completed and pending tasks, active branch, latest verified checkpoint, exact next action.
- `requirements.md`: approved functional and non-functional requirements.
- `decision-register.md`: every decision, its status, rationale, alternatives and discussion references.
- `open-questions.md`: unresolved questions needing my input.
- `workflows.md`: role-based workflows, including multi-role people.
- `ui-ux-design.md`: approved layouts, interface specifications and design decisions (with `mockups/`).
- `implementation-plan.md`: approved phased plans.
- `test-strategy.md`: testing approach, coverage, acceptance criteria and results.
- `existing-implementation-audit.md`: the `active_role` and switcher inventory, plus the current chair, dean and parent screens, with keep/replace/retire recommendations.

### Resume Capability

On every new or resumed session, first read these documents and the Git state. Determine:

- the last verified checkpoint;
- the stage;
- pending approvals;
- the branch;
- the next action.

Resume exactly where work stopped, without repeating or skipping work.

Before stopping or reaching a context limit, update the progress documents with:

- the verified state;
- outstanding tasks;
- decisions;
- exact resume instructions.

Never mark unfinished work complete.

### Decision Preservation

Keep a permanent decision register. If new information conflicts with an approved decision, here or in the User Profile or Messages registers, flag it and consult me before changing anything. Never silently modify approved requirements, designs, rules or plans.

### Failure Recovery

If a test fails, a task errors, a subagent returns incomplete work, or a phase fails its acceptance criteria, stay in the current phase. Then:

1. Find the root cause.
2. Fix it.
3. Rerun the tests.
4. Verify before moving on.

Document failures and attempted fixes. Never report verification without real test results.

### Strict Approval Gates

These transitions always require my explicit approval:

- Requirements discovery → brainstorming and design.
- Brainstorming and design → implementation planning.
- Implementation planning → development.
- Each phase → the next, after I confirm `done committing`.

Never advance through these gates independently.

## General Orchestration Rules

- Use the installed Superpowers skills rather than imitating their workflows. Inspect available skills before invoking them. If one is missing, explain and propose an alternative.
- Use subagents strategically for research, implementation, testing and review.
- Keep the documentation persistent and synchronized with actual development.
- Do not make significant product or architectural decisions without consulting me.
- Prioritize security, maintainability, accessibility, usability and consistency with the existing application. UI/UX carries equal weight with function.
- Do not perform destructive database operations or remove existing functionality without explicit approval.
- Never proceed with failing tests or unresolved critical issues.
- Do not create or merge the final pull request.

Local environment note: XAMPP MySQL on :3306 is broken; do not repair it. PHP tests run on the scratch MariaDB on :3307:

```
env 'database.tests.port=3307' 'database.tests.hostname=127.0.0.1' vendor/bin/phpunit
```

See `docs/feature-development/group-activities/test-strategy.md`. Playwright may not run locally; record it as NOT RUN when so.

**Immediate instruction:** Begin Stage 1.

1. Inspect the current role switcher, `ActiveRoleService`, every `active_role` read, the related filters, session handling and dashboards, the chair, dean and parent screens, and the User Profile decisions listed above.
2. Set up the persistent workspace and its resume and recovery mechanism.
3. Invoke `grill-me`.

Treat this as fresh product discovery. Ask me only one question at a time, with comprehensive suggestions and alternatives. I will make every product, design, architectural and implementation decision through our discussion.
