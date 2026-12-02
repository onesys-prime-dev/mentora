import { describe, expect, it } from "vitest";
import { gradeDistributionChartConfig, instructorActivityChartConfig } from "../../../resources/js/pages/monitor-program/monitor-program.js";

describe("gradeDistributionChartConfig", () => {
    it("keeps the bucket order given, worst-grade bucket first", () => {
        const config = gradeDistributionChartConfig({ "0-59": 1, "60-69": 0, "90-100": 2 });

        expect(config.data.labels).toEqual(["0-59", "60-69", "90-100"]);
        expect(config.data.datasets[0].data).toEqual([1, 0, 2]);
    });

    it("renders with no graded offerings as all-zero buckets, not an error", () => {
        const config = gradeDistributionChartConfig({ "0-59": 0, "60-69": 0 });

        expect(config.data.datasets[0].data).toEqual([0, 0]);
    });
});

describe("instructorActivityChartConfig", () => {
    it("draws content updates and announcements per instructor", () => {
        const config = instructorActivityChartConfig([{ label: "Tess Tan", content: 3, announcements: 1 }]);

        expect(config.data.labels).toEqual(["Tess Tan"]);
        expect(config.data.datasets.map((set) => set.data)).toEqual([[3], [1]]);
    });

    it("renders no instructors as an empty chart, not an error", () => {
        expect(instructorActivityChartConfig([]).data.labels).toEqual([]);
    });
});
