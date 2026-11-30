/**
 * Edit mode on the home (D3), without a page reload.
 *
 * Markup contract (pages/home/index.php, partials/edit-cell.php):
 *   [data-home]                     the part of the page that is redrawn
 *   form#home-layout                every edit button is a submit button with form="home-layout",
 *                                   name="op" value="toggle|up|down" + "|" + key, or name="reset"
 *   [data-layout-status]            a polite live region that says what happened
 *   [data-home-rail], [data-home-others]  columns that scroll on their own (their place is kept)
 *
 * Without this script the buttons post the form and the server sends the page back in edit mode. With it,
 * the same post is sent by fetch (it follows that redirect), the new [data-home] is swapped in, focus goes back
 * to the button that was pressed (or that card's Hide/Show when it can no longer move) and the change is
 * announced. The selected phone tab ([data-phone-tab], shared/phone-tabs.js) is selected again, so a phone stays
 * on the section being edited. A press while a save is on its way is ignored (two saves would race). A failed
 * save leaves the page as it was, with the swap's notice.
 */

import { swapContent } from "../../shared/spa/swap.js";

const SAID = { up: "Moved up.", down: "Moved down.", reset: "Back to the default layout." };

const bound = new WeakSet();

let saving = false;

function said(name, value, home) {
    if (name === "reset") {
        return SAID.reset;
    }

    const [op, key] = value.split("|");

    if (op !== "toggle") {
        return SAID[op] ?? "";
    }

    const cell = home.querySelector(`[data-layout-key="${CSS.escape(key)}"]`);

    return cell?.hasAttribute("data-layout-hidden") ? "Hidden." : "Shown.";
}

function refocus(home, name, value) {
    if (name !== "op") {
        home.querySelector('button[name="reset"]')?.focus();

        return;
    }

    const same = home.querySelector(`button[name="op"][value="${CSS.escape(value)}"]`);
    const key = value.split("|")[1];

    (same && !same.disabled ? same : home.querySelector(`button[name="op"][value="${CSS.escape(`toggle|${key}`)}"]`))?.focus();
}

/** Wires the home's edit form (delegated, so it survives each redraw). Safe to call again. */
export function bindEditMode(doc = document) {
    if (bound.has(doc)) {
        return;
    }

    bound.add(doc);

    doc.addEventListener("submit", async (event) => {
        const form = event.target;

        if (form.id !== "home-layout") {
            return;
        }

        event.preventDefault();

        if (saving) {
            return;
        }

        const home = doc.querySelector("[data-home]");
        const button = event.submitter;
        const name = button?.name ?? "";
        const value = button?.value ?? "";
        const body = new FormData(form);

        if (name) {
            body.append(name, value);
        }

        const scrolls = [...home.querySelectorAll("[data-home-rail], [data-home-others]")].map((el) => el.scrollTop);
        const tab = home.querySelector('[data-phone-tab][aria-selected="true"]')?.dataset.phoneTab;

        saving = true;

        const swapped = await swapContent(home, async () => {
            const response = await fetch(form.action, { method: "POST", body, credentials: "same-origin" });

            if (!response.ok) {
                throw new Error(`Layout not saved (${response.status})`);
            }

            const next = new DOMParser().parseFromString(await response.text(), "text/html").querySelector("[data-home]");

            if (!next) {
                throw new Error("Layout saved, but the home did not come back");
            }

            return next.innerHTML;
        }, { mode: "refresh" }).finally(() => {
            saving = false;
        });

        if (!swapped) {
            return;
        }

        home.querySelectorAll("[data-home-rail], [data-home-others]").forEach((el, i) => {
            el.scrollTop = scrolls[i] ?? 0;
        });

        doc.dispatchEvent(new CustomEvent("content:swapped"));

        // The tabs are bound again by now; a click selects the tab (and its panels) the person was on.
        if (tab) {
            home.querySelector(`[data-phone-tab="${CSS.escape(tab)}"]`)?.click();
        }

        refocus(home, name, value);

        const status = home.querySelector("[data-layout-status]");

        if (status) {
            status.textContent = said(name, value, home);
        }
    });
}
