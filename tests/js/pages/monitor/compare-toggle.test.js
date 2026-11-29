// @vitest-environment jsdom
import { describe, expect, it, vi } from "vitest";

vi.mock("../../../../resources/js/pages/monitor-program/monitor-program.js", () => ({}));

const { initCompareToggle } = await import("../../../../resources/js/pages/monitor/monitor.js");

describe("Compare's Show as table", () => {
    it("swaps the bar chart for its table and back, and says which is showing", () => {
        document.body.innerHTML = `
            <button type="button" data-compare-toggle aria-pressed="false" aria-controls="compare-table">Show as table</button>
            <div id="compare-chart"></div>
            <div id="compare-table" hidden></div>`;
        initCompareToggle(document);

        const button = document.querySelector("[data-compare-toggle]");
        const chart = document.getElementById("compare-chart");
        const table = document.getElementById("compare-table");

        button.click();
        expect(button.getAttribute("aria-pressed")).toBe("true");
        expect(table.hidden).toBe(false);
        expect(chart.hidden).toBe(true);

        button.click();
        expect(button.getAttribute("aria-pressed")).toBe("false");
        expect(table.hidden).toBe(true);
        expect(chart.hidden).toBe(false);
    });
});
