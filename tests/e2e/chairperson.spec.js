// Chairperson role end to end (branch test/e2e-chairperson, the chairperson
// plan's closing branch): sign-in lands on the one home (D22), a
// dual-role user sees both roles there and reaches both areas, a role that
// isn't held is denied rather than erroring, and ordinary instructor flows
// are unaffected by any of this.
import { expect, test } from "@playwright/test";
import { submitLoginForm } from "./support/sign-in.js";

const CHAIRPERSON = { email: "chairperson1@mentora.test", password: "Chairperson123!" };
const DUAL_ROLE = { email: "chairperson2@mentora.test", password: "Chairperson123!" };
const INSTRUCTOR = { email: "instructor1@mentora.test", password: "Instructor123!" };

const profileMenuButton = (page) => page.locator("#profile-menu-button");
const profileRole = (page) => page.locator("[data-profile-roles]");

/** Opens the account menu, where the role switcher and the roles line live. */
async function openProfileMenu(page) {
    await profileMenuButton(page).click();
    await expect(page.locator("#profile-menu-panel")).toBeVisible();
}

test("A chairperson signs in and lands on the home with their section", async ({ page }) => {
    await submitLoginForm(page, CHAIRPERSON.email, CHAIRPERSON.password);

    await expect(page).toHaveURL(/\/(index\.php)?$/);
    await expect(page.locator('[data-home-section="chairperson"]')).toHaveCount(1);

    await openProfileMenu(page);
    await expect(profileRole(page)).toHaveText("Chairperson");
});

test("A dual-role chairperson reaches the instructor area by URL and back, and the app follows", async ({ page }) => {
    await submitLoginForm(page, DUAL_ROLE.email, DUAL_ROLE.password);

    // The one home holds both roles, the highest (chairperson) first.
    await expect(page).toHaveURL(/\/(index\.php)?$/);
    await expect(page.locator("[data-home-section]").first()).toHaveAttribute("data-home-section", "chairperson");
    await expect(page.locator('[data-home-section="instructor"]')).toHaveCount(1);

    // Both old dashboards still let them in, and lead to the same home.
    await page.goto("/instructor/dashboard");
    await expect(page).toHaveURL(/\/(index\.php)?$/);
    await page.goto("/chairperson/dashboard");
    await expect(page).toHaveURL(/\/(index\.php)?$/);
    await page.goto("/monitor?tab=program");
    await expect(page.getByRole("heading", { name: "Monitor", level: 1 })).toBeVisible();
});

test("An instructor is denied direct access to a chairperson-only page", async ({ page }) => {
    await submitLoginForm(page, INSTRUCTOR.email, INSTRUCTOR.password);
    await expect(page).toHaveURL(/\/(index\.php)?$/);

    await page.goto("/chairperson/monitor-program");

    // RoleFilter sends an unauthorized role to the home rather than erroring.
    await expect(page).toHaveURL(/\/(index\.php)?$/);
    await expect(page.locator('[data-home-section="chairperson"]')).toHaveCount(0);
});

test("A signed-out visitor hitting a chairperson URL directly is sent to log in", async ({ page }) => {
    await page.goto("/chairperson/dashboard");

    await expect(page).toHaveURL(/\/login$/);
});

test("Instructor regression: an ordinary instructor's own dashboard and courses are unaffected", async ({ page }) => {
    await submitLoginForm(page, INSTRUCTOR.email, INSTRUCTOR.password);

    await expect(page).toHaveURL(/\/(index\.php)?$/);
    await openProfileMenu(page);
    await expect(profileRole(page)).toHaveText("Instructor");

    await page.goto("/courses?tab=teaching");
    await expect(page.getByRole("heading", { name: "Courses" })).toBeVisible();
});
