import { afterEach, describe, expect, it, vi } from "vitest";

/**
 * On the one Calendar (D28) the course picks the role (D1): each course carries its role's API addresses and
 * abilities, so adding to it and moving its deadlines go through that role's own routes. Assessments and
 * announcements take only courses the person may change; a reminder takes any course.
 */

const course = (id, role, abilities) => ({
    offering_id: id, course_code: `C${id}`, section_code: "A", role,
    courses_api: `/${role}/api/courses`, calendar_api: `/${role}/api/calendar`,
    ...(abilities ? { abilities } : {}),
});

const courses = [
    course(1, "instructor", { content: true, announcements: true }),
    course(2, "chairperson", { content: true, announcements: false }),
    course(3, "student"),
];

const events = [
    { kind: "assessment", id: 5, date: "2026-11-10", time: "5:00 PM", title: "Own quiz", course: "C1 - A", offering_id: 1, source: "instructor" },
    { kind: "assessment", id: 6, date: "2026-11-10", time: "5:00 PM", title: "Program quiz", course: "C2 - A", offering_id: 2, source: "chairperson" },
    { kind: "assessment", id: 7, date: "2026-11-10", time: "5:00 PM", title: "Studied quiz", course: "C3 - A", offering_id: 3, source: "student" },
];

let fetch;

const mount = async () => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2026-11-10T09:00:00"));
    fetch = vi.spyOn(window, "fetch").mockResolvedValue({ ok: true, json: async () => ({ success: true, modules: [], events }) });
    document.body.innerHTML = `
        <div id="calendar-app"
             data-today="2026-11-10" data-role="chairperson"
             data-api-base="/chairperson/api/calendar" data-events-url="/calendar/events" data-courses-api-base="/chairperson/api/courses"
             data-initial-events='${JSON.stringify(events)}'
             data-courses='${JSON.stringify(courses)}'
             data-assessment-types="[]" data-abilities="{}">
            <button data-calendar-nav="prev"></button><button data-calendar-nav="next"></button><button data-calendar-today></button>
            <span data-calendar-label></span>
            <button data-calendar-view="day"></button><button data-calendar-view="month"></button><button data-calendar-view="year"></button>
            <div id="calendar-body"></div>
        </div>
        <div id="calendar-modal" class="hidden"><span data-calendar-modal-title></span><button data-calendar-modal-close></button><div data-calendar-modal-body></div></div>`;

    vi.resetModules();
    await import("../../../../resources/js/pages/calendar/calendar.js");
    document.querySelector('[data-calendar-cell="2026-11-10"]').click();
};

const modalBody = () => document.querySelector("[data-calendar-modal-body]");
const action = (name) => modalBody().querySelector(`[data-calendar-action="${name}"]`).click();
const options = () => [...modalBody().querySelectorAll("[name=offering_id] option")].map((o) => o.value);

afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
    document.body.innerHTML = "";
});

describe("the course picks the role", () => {
    it("offers a deadline edit only on courses taught or overseen, each through its own role", async () => {
        await mount();

        const edits = [...modalBody().querySelectorAll("[data-calendar-edit-deadline]")].map((b) => b.dataset.calendarEditDeadline);
        expect(edits).toEqual(["5", "6"]);

        modalBody().querySelector('[data-calendar-edit-deadline="5"]').click();
        const form = modalBody().querySelector('[data-calendar-form="edit-deadline"]');
        // jsdom has no named form fields (form.due_date); a browser does.
        ["due_date", "due_time"].forEach((name) => { form[name] = form.elements.namedItem(name); });
        form.dispatchEvent(new Event("submit", { cancelable: true }));
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledWith("/instructor/api/courses/1/assessments/5", expect.objectContaining({ method: "PATCH" })));
    });

    it("sends the add-assessment requests to the selected course's role", async () => {
        await mount();
        action("add-assessment");

        expect(options()).toEqual(["1", "2"]);
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledWith("/instructor/api/courses/1/modules/picker", expect.anything()));

        const select = modalBody().querySelector("[name=offering_id]");
        select.value = "2";
        select.dispatchEvent(new Event("change"));
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledWith("/chairperson/api/courses/2/modules/picker", expect.anything()));
    });

    it("lets a reminder name any course", async () => {
        await mount();
        action("add-reminder");

        expect(options()).toEqual(expect.arrayContaining(["1", "2", "3"]));
    });

    it("files a reminder through the chosen course's role, and through the page's with no course", async () => {
        const submit = (offeringId) => {
            action("add-reminder");
            const form = modalBody().querySelector('[data-calendar-form="reminder"]');
            // jsdom has no named form fields (form.title is the title attribute there); a browser does.
            ["title", "note", "remind_date", "remind_time", "offering_id"].forEach((name) => Object.defineProperty(form, name, { value: form.elements.namedItem(name) }));
            form.title.value = "Bring notes";
            form.offering_id.value = offeringId;
            form.dispatchEvent(new Event("submit", { cancelable: true }));
        };

        await mount();
        submit("3");
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledWith("/student/api/calendar/reminders", expect.objectContaining({ method: "POST" })));

        document.querySelector('[data-calendar-cell="2026-11-10"]').click();
        submit("");
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledWith("/chairperson/api/calendar/reminders", expect.objectContaining({ method: "POST" })));
    });
});
