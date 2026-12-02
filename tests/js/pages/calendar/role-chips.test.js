import { afterEach, describe, expect, it, vi } from "vitest";
import { hiddenSources, renderRoleChips, sourceEdge, visibleEvents } from "../../../../resources/js/pages/calendar/role-chips.js";

/**
 * The role chips above the calendar and the schedule (D28): one toggle per source of events, which shows or hides
 * that source's events on the page only. Nothing about them is remembered.
 */

const sources = [
    { key: "instructor", role: "instructor", label: "Instructor" },
    { key: "student", role: "student", label: "Student" },
    { key: "child-7", role: "parent", label: "Parent: Ana" },
];

const events = [
    { kind: "assessment", id: 1, date: "2026-11-10", title: "Quiz I set", source: "instructor" },
    { kind: "assessment", id: 2, date: "2026-11-10", title: "Quiz I take", source: "student" },
    { kind: "announcement", id: 3, date: "2026-11-10", title: "Ana's essay", source: "child-7" },
    { kind: "reminder", id: 4, date: "2026-11-10", title: "Mine", source: null },
];

const mountChips = (list = sources, onChange = () => {}) => {
    document.body.innerHTML = '<div data-role-chips></div>';
    const box = document.querySelector("[data-role-chips]");
    renderRoleChips(box, list, onChange);

    return box;
};

const chips = () => [...document.querySelectorAll("[data-role-chip]")];

afterEach(() => {
    document.body.innerHTML = "";
});

describe("role chips", () => {
    it("shows one pressed chip per source, in the order given", () => {
        mountChips();

        expect(chips().map((c) => c.textContent.trim())).toEqual(["Instructor", "Student", "Parent: Ana"]);
        expect(chips().map((c) => c.getAttribute("aria-pressed"))).toEqual(["true", "true", "true"]);
        expect(chips().every((c) => c.tagName === "BUTTON" && c.type === "button")).toBe(true);
    });

    it("toggles aria-pressed on each press and reports what is hidden", () => {
        const onChange = vi.fn();
        mountChips(sources, onChange);

        chips()[1].click();
        expect(chips()[1].getAttribute("aria-pressed")).toBe("false");
        expect([...onChange.mock.lastCall[0]]).toEqual(["student"]);

        chips()[1].click();
        expect(chips()[1].getAttribute("aria-pressed")).toBe("true");
        expect([...onChange.mock.lastCall[0]]).toEqual([]);
    });

    it("hides events of an unpressed chip", () => {
        const box = mountChips();

        chips()[0].click();
        chips()[2].click();

        // Personal reminders belong to no role and always show.
        expect(visibleEvents(events, hiddenSources(box)).map((e) => e.id)).toEqual([2, 4]);
    });

    it("hides marked elements of an unpressed chip", () => {
        document.body.innerHTML = `
            <div data-role-chips></div>
            <a data-source="instructor">Taught</a>
            <a data-source="student">Studied</a>`;
        const box = document.querySelector("[data-role-chips]");
        renderRoleChips(box, sources.slice(0, 2), (hidden) => {
            document.querySelectorAll("[data-source]").forEach((el) => { el.hidden = hidden.has(el.dataset.source); });
        });

        chips()[0].click();

        expect(document.querySelector('[data-source="instructor"]').hidden).toBe(true);
        expect(document.querySelector('[data-source="student"]').hidden).toBe(false);
    });

    it("presses only the source named (a child's old calendar page), and ignores one it does not have", () => {
        document.body.innerHTML = '<div data-role-chips></div>';
        const box = document.querySelector("[data-role-chips]");

        const hidden = renderRoleChips(box, sources, () => {}, "child-7");

        expect(chips().map((c) => c.getAttribute("aria-pressed"))).toEqual(["false", "false", "true"]);
        expect([...hidden]).toEqual(["instructor", "student"]);
        expect(visibleEvents(events, hidden).map((e) => e.id)).toEqual([3, 4]);

        expect([...renderRoleChips(box, sources, () => {}, "child-99")]).toEqual([]);
        expect(chips().map((c) => c.getAttribute("aria-pressed"))).toEqual(["true", "true", "true"]);
    });

    it("no chips with one role", () => {
        const box = mountChips(sources.slice(0, 1));

        expect(chips()).toHaveLength(0);
        expect(box.hidden).toBe(true);
        expect(visibleEvents(events, hiddenSources(box))).toHaveLength(4);
    });

    it("state not persisted", () => {
        const local = vi.spyOn(Storage.prototype, "setItem");

        mountChips();
        chips()[0].click();
        expect(local).not.toHaveBeenCalled();
        expect(document.cookie).toBe("");

        // A fresh page starts with every chip pressed again.
        mountChips();
        expect(chips().map((c) => c.getAttribute("aria-pressed"))).toEqual(["true", "true", "true"]);
    });
});

describe("role chips on the calendar", () => {
    it("hides events of an unpressed chip without fetching again", async () => {
        const fetch = vi.spyOn(window, "fetch");
        document.body.innerHTML = `
            <div id="calendar-app"
                 data-today="2026-11-10" data-role="instructor"
                 data-api-base="/instructor/api/calendar" data-events-url="/calendar/events" data-courses-api-base="/instructor/api/courses"
                 data-sources='${JSON.stringify(sources.slice(0, 2))}'
                 data-initial-events='${JSON.stringify(events.slice(0, 2))}'
                 data-courses="[]" data-assessment-types="[]">
                <div data-role-chips></div>
                <button data-calendar-nav="prev"></button><button data-calendar-nav="next"></button><button data-calendar-today></button>
                <span data-calendar-label></span>
                <button data-calendar-view="day"></button><button data-calendar-view="month"></button><button data-calendar-view="year"></button>
                <div id="calendar-body"></div>
            </div>
            <div id="calendar-modal" class="hidden"><span data-calendar-modal-title></span><button data-calendar-modal-close></button><div data-calendar-modal-body></div></div>`;

        vi.resetModules();
        await import("../../../../resources/js/pages/calendar/calendar.js");

        const cell = () => document.querySelector('[data-calendar-cell="2026-11-10"]').textContent;
        expect(cell()).toContain("Quiz I set");
        expect(cell()).toContain("Quiz I take");

        document.querySelector('[data-role-chip="student"]').click();

        expect(cell()).toContain("Quiz I set");
        expect(cell()).not.toContain("Quiz I take");
        expect(fetch).not.toHaveBeenCalled();
    });

    it("opens with only the named source shown, when the page names one", async () => {
        document.body.innerHTML = `
            <div id="calendar-app"
                 data-today="2026-11-10" data-role="instructor"
                 data-api-base="/instructor/api/calendar" data-events-url="/calendar/events" data-courses-api-base="/instructor/api/courses"
                 data-sources='${JSON.stringify([sources[0], sources[2]])}' data-only-source="child-7"
                 data-initial-events='${JSON.stringify([events[0], events[2]]).replace(/'/g, "&#39;")}'
                 data-courses="[]" data-assessment-types="[]">
                <div data-role-chips></div>
                <button data-calendar-nav="prev"></button><button data-calendar-nav="next"></button><button data-calendar-today></button>
                <span data-calendar-label></span>
                <button data-calendar-view="day"></button><button data-calendar-view="month"></button><button data-calendar-view="year"></button>
                <div id="calendar-body"></div>
            </div>
            <div id="calendar-modal" class="hidden"><span data-calendar-modal-title></span><button data-calendar-modal-close></button><div data-calendar-modal-body></div></div>`;

        vi.resetModules();
        await import("../../../../resources/js/pages/calendar/calendar.js");

        const cell = () => document.querySelector('[data-calendar-cell="2026-11-10"]').textContent;
        expect(cell()).toContain("Ana's essay");
        expect(cell()).not.toContain("Quiz I set");

        document.querySelector('[data-role-chip="instructor"]').click();
        expect(cell()).toContain("Quiz I set");
    });
});

describe("a parent's children", () => {
    const children = [
        { key: "child-1", role: "parent", label: "Ann" },
        { key: "child-2", role: "parent", label: "Ben" },
    ];

    it("get distinct colours on the chips and on their events", () => {
        document.body.innerHTML = '<div data-role-chips></div>';
        renderRoleChips(document.querySelector("[data-role-chips]"), children, () => {});

        const dots = [...document.querySelectorAll("[data-role-chip] span")].map((d) => d.className);
        expect(dots[0]).not.toBe(dots[1]);
        expect(sourceEdge(children, "child-1")).not.toBe(sourceEdge(children, "child-2"));
    });
});
