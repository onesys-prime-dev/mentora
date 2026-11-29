/*
|--------------------------------------------------------------------------
| Monitor — the grade and activity charts, and Compare's table toggle
|--------------------------------------------------------------------------
| Every number is server-rendered. The charts come from Monitor Program's
| script (data already on #monitor-program-charts). "Show as table" swaps the
| Compare bar chart for its table and back; the button's pressed state says
| which one is showing.
|--------------------------------------------------------------------------
*/

import "../monitor-program/monitor-program.js";

export function initCompareToggle(root = document) {
    const button = root.querySelector("[data-compare-toggle]");
    const chart = root.querySelector("#compare-chart");
    const table = root.querySelector("#compare-table");

    if (!button || !chart || !table) {
        return;
    }

    button.addEventListener("click", () => {
        const showTable = button.getAttribute("aria-pressed") !== "true";

        button.setAttribute("aria-pressed", String(showTable));
        table.hidden = !showTable;
        chart.hidden = showTable;
    });
}

initCompareToggle();
