import { expect } from "@playwright/test";

/**
 * Opens the header's Apps menu. A click that lands before the menu's script has attached does nothing (seen in CI:
 * TC-GGR-01, TC-GGR-07), so it is repeated until the panel shows.
 */
export async function openAppsMenu(page) {
    await expect(async () => {
        await page.locator("#app-menu-button").click({ timeout: 2_000 });
        await expect(page.locator("#app-menu-panel")).toBeVisible({ timeout: 2_000 });
    }).toPass({ timeout: 20_000 });
}
