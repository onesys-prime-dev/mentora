import { renderRoleChips } from "../calendar/role-chips.js";

// The Schedule's role chips (D28): a press hides or shows that role's classes, in the grid and in the phone list.
const chips = document.querySelector("[data-role-chips]");

renderRoleChips(chips, JSON.parse(chips?.dataset.sources || "[]"), (hidden) => {
    document.querySelectorAll("[data-source]").forEach((block) => {
        block.hidden = hidden.has(block.dataset.source);
    });
});
