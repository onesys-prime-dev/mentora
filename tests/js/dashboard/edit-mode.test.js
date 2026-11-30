// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { bindEditMode } from "../../../resources/js/pages/dashboard/edit-mode.js";
import "../../../resources/js/shared/phone-tabs.js";

/** The home in edit mode: two cards in the given order, some hidden, opened on phone tab `tab` (as the server sends it). */
function home(order = ["student:a", "student:b"], hidden = [], tab = "needs") {
    const tabButton = (key) => `<button type="button" role="tab" data-phone-tab="${key}" aria-selected="${key === tab}"${key === tab ? "" : " tabindex=\"-1\""}>${key}</button>`;

    const cell = (key, i) => `
        <div data-layout-key="${key}"${hidden.includes(key) ? " data-layout-hidden" : ""}>
            <button type="submit" form="home-layout" name="op" value="toggle|${key}">${hidden.includes(key) ? "Show" : "Hide"}</button>
            <button type="submit" form="home-layout" name="op" value="up|${key}"${i === 0 ? " disabled" : ""}>Move up</button>
            <button type="submit" form="home-layout" name="op" value="down|${key}"${i === order.length - 1 ? " disabled" : ""}>Move down</button>
        </div>`;

    return `
        <form id="home-layout" method="post" action="/dashboard/layout" hidden><input name="csrf_test_name" value="t"></form>
        <p role="status" data-layout-status></p>
        <button type="submit" form="home-layout" name="reset" value="1">Reset to default</button>
        <div data-phone-tabs><div role="tablist">${tabButton("needs")}${tabButton("student")}</div></div>
        <div data-phone-panel="needs"${tab === "needs" ? " data-phone-active" : ""}></div>
        <div data-home-others><section data-phone-panel="student"${tab === "student" ? " data-phone-active" : ""}>${order.map(cell).join("")}</section></div>`;
}

function page(inner = home()) {
    document.body.innerHTML = `<div data-home data-home-editing>${inner}</div>`;
}

function serve(inner, status = 200) {
    const fetchMock = vi.fn(async () => new Response(`<html><body><div data-home>${inner}</div></body></html>`, { status }));
    vi.stubGlobal("fetch", fetchMock);

    return fetchMock;
}

const keys = () => [...document.querySelectorAll("[data-layout-key]")].map((el) => el.dataset.layoutKey);
const settle = () => new Promise((resolve) => setTimeout(resolve, 0));
const press = async (value, name = "op") => {
    document.querySelector(`button[name="${name}"][value="${value}"]`).click();
    await settle();
    await settle();
};

bindEditMode(document);

afterEach(() => {
    document.body.innerHTML = "";
});

describe("home edit mode", () => {
    it("posts the pressed button with the form's token and redraws the home in place", async () => {
        page();
        const fetchMock = serve(home(["student:b", "student:a"]));

        await press("up|student:b");

        expect(fetchMock).toHaveBeenCalledTimes(1);
        const [url, init] = fetchMock.mock.calls[0];
        expect(String(url)).toContain("/dashboard/layout");
        expect(init.method).toBe("POST");
        expect(init.body.get("op")).toBe("up|student:b");
        expect(init.body.get("csrf_test_name")).toBe("t");
        expect(keys()).toEqual(["student:b", "student:a"]);
        expect(document.querySelector("[data-layout-status]").textContent).toBe("Moved up.");
    });

    it("keeps focus on the card's Hide/Show when it can no longer move that way", async () => {
        page();
        serve(home(["student:b", "student:a"]));

        await press("up|student:b");

        expect(document.activeElement).toBe(document.querySelector('button[value="toggle|student:b"]'));
    });

    it("keeps focus on the pressed button and says whether the card is hidden", async () => {
        page();
        serve(home(["student:a", "student:b"], ["student:a"]));

        await press("toggle|student:a");

        expect(document.activeElement).toBe(document.querySelector('button[value="toggle|student:a"]'));
        expect(document.activeElement.textContent).toBe("Show");
        expect(document.querySelector("[data-layout-status]").textContent).toBe("Hidden.");
    });

    it("sends reset and says so", async () => {
        page(home(["student:b", "student:a"]));
        const fetchMock = serve(home());

        await press("1", "reset");

        expect(fetchMock.mock.calls[0][1].body.get("reset")).toBe("1");
        expect(keys()).toEqual(["student:a", "student:b"]);
        expect(document.querySelector("[data-layout-status]").textContent).toBe("Back to the default layout.");
    });

    it("keeps a phone on the tab it was on and focuses the button in that visible panel", async () => {
        page(home(["student:a", "student:b"], [], "student"));
        // A reset comes back opened on "Needs you", as the server sends it without a card's role.
        serve(home(["student:a", "student:b"], ["student:a"]));

        await press("toggle|student:a");

        const tab = (k) => document.querySelector(`[data-phone-tab="${k}"]`);
        expect(tab("student").getAttribute("aria-selected")).toBe("true");
        expect(tab("needs").getAttribute("aria-selected")).toBe("false");
        expect(document.querySelector('[data-phone-panel="student"]').hasAttribute("data-phone-active")).toBe(true);
        expect(document.querySelector('[data-phone-panel="needs"]').hasAttribute("data-phone-active")).toBe(false);
        expect(document.activeElement).toBe(document.querySelector('[data-phone-panel="student"] button[value="toggle|student:a"]'));
    });

    it("ignores a second press while a save is on its way", async () => {
        page();
        let finish;
        const fetchMock = vi.fn(() => new Promise((resolve) => {
            finish = () => resolve(new Response(`<div data-home>${home(["student:b", "student:a"])}</div>`));
        }));
        vi.stubGlobal("fetch", fetchMock);

        document.querySelector('button[value="down|student:a"]').click();
        await settle();
        document.querySelector('button[value="toggle|student:b"]').click();
        await settle();
        finish();
        await settle();
        await settle();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(keys()).toEqual(["student:b", "student:a"]);
    });

    it("leaves the page as it was when the save is refused", async () => {
        page();
        serve("refused", 422);
        vi.spyOn(console, "error").mockImplementation(() => {});

        await press("down|student:a");

        expect(keys()).toEqual(["student:a", "student:b"]);
        expect(document.querySelector("[data-layout-status]").textContent).toBe("");
    });
});
