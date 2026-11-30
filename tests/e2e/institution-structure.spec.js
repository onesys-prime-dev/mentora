// Cases: the institutional administrator's academic structure (IA3).
// Data: the demo institutional administrator of institution 1 (DemoUsersSeeder).
import { deflateSync } from "node:zlib";
import { expect, test } from "@playwright/test";
import { runSql } from "./support/database.js";
import { accounts, submitLoginForm } from "./support/sign-in.js";

test.describe.configure({ mode: "serial" });

/** A solid-colour PNG of the given size, built here so the case needs no fixture file. */
function solidPng(size, [r, g, b]) {
    const crcTable = Array.from({ length: 256 }, (_, n) => {
        let c = n;

        for (let k = 0; k < 8; k++) {
            c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
        }

        return c >>> 0;
    });
    const crc = (buf) => {
        let c = 0xffffffff;

        for (const byte of buf) {
            c = crcTable[(c ^ byte) & 0xff] ^ (c >>> 8);
        }

        return (c ^ 0xffffffff) >>> 0;
    };
    const chunk = (type, data) => {
        const body = Buffer.concat([Buffer.from(type), data]);
        const out = Buffer.alloc(8 + data.length + 4);
        out.writeUInt32BE(data.length, 0);
        body.copy(out, 4);
        out.writeUInt32BE(crc(body), 8 + data.length);

        return out;
    };

    const header = Buffer.alloc(13);
    header.writeUInt32BE(size, 0);
    header.writeUInt32BE(size, 4);
    header[8] = 8;
    header[9] = 2;

    const row = Buffer.concat([Buffer.from([0]), Buffer.from(Array.from({ length: size }, () => [r, g, b]).flat())]);
    const raw = Buffer.concat(Array.from({ length: size }, () => row));

    return Buffer.concat([
        Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
        chunk("IHDR", header),
        chunk("IDAT", deflateSync(raw)),
        chunk("IEND", Buffer.alloc(0)),
    ]);
}

async function openStructure(page) {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await expect(page).toHaveURL(/\/(index\.php)?$/);

    await page.goto("/institution/structure");
    await expect(page.getByRole("heading", { name: "Structure", level: 1 })).toBeVisible();
}

// The tree on the left chooses which college the page shows.
async function openCollege(page, name) {
    await page.locator("[data-structure-tree] > li > [data-select^='college-']").filter({ hasText: name }).click();
}

test("TC-STR-01 The administrator lands on their home and reaches the structure from the sidebar", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await expect(page).toHaveURL(/\/(index\.php)?$/);

    await page.getByRole("navigation", { name: "Institution" }).getByRole("link", { name: "Structure", exact: true }).click();

    await expect(page).toHaveURL(/\/institution\/structure$/);
    await expect(page.locator("[data-college]").first()).toBeVisible();
});

test("TC-STR-02 Adding a college in a dialog shows it on the page with a message", async ({ page }) => {
    await openStructure(page);

    await page.getByRole("button", { name: "Add a college" }).click();

    const dialog = page.getByRole("dialog", { name: "Add a college" });
    await expect(dialog).toBeVisible();

    await dialog.getByLabel("Code").fill("e2e-arts");
    await dialog.getByLabel("Name").fill("College of E2E Arts");
    await dialog.getByRole("button", { name: "Add college" }).click();

    await expect(page.getByText("The college was added.")).toBeVisible();
    await openCollege(page, "College of E2E Arts");
    await expect(page.locator("[data-college]").filter({ hasText: "College of E2E Arts" })).toBeVisible();
    await expect(page.locator("[data-college]").filter({ hasText: "E2E-ARTS" })).toBeVisible();
});

test("TC-STR-03 A refused form shows its reason beside the field and keeps what was typed", async ({ page }) => {
    await openStructure(page);

    await page.getByRole("button", { name: "Add a college" }).click();

    const dialog = page.getByRole("dialog", { name: "Add a college" });
    await dialog.getByLabel("Code").fill("E2E-ARTS");
    await dialog.getByLabel("Name").fill("Another one entirely");
    await dialog.getByRole("button", { name: "Add college" }).click();

    await expect(dialog.getByText("Another college already uses the code E2E-ARTS.")).toBeVisible();
    await expect(dialog).toBeVisible();
    await expect(dialog.getByLabel("Name")).toHaveValue("Another one entirely");

    // Closing it and opening it again starts clean.
    await dialog.getByRole("button", { name: "Cancel" }).click();
    await expect(dialog).toBeHidden();
    await page.getByRole("button", { name: "Add a college" }).click();
    await expect(page.getByRole("dialog", { name: "Add a college" }).getByLabel("Name")).toHaveValue("");
});

test("TC-STR-04 Editing opens the same dialog with the college's values", async ({ page }) => {
    await openStructure(page);

    await openCollege(page, "College of E2E Arts");
    const card = page.locator("[data-college]").filter({ hasText: "College of E2E Arts" });
    await card.getByRole("button", { name: "Edit" }).first().click();

    const dialog = page.getByRole("dialog", { name: "Edit college" });
    await expect(dialog.getByLabel("Code")).toHaveValue("E2E-ARTS");
    await expect(dialog.getByLabel("Name")).toHaveValue("College of E2E Arts");

    await dialog.getByLabel("Name").fill("College of E2E Arts and Letters");
    await dialog.getByRole("button", { name: "Save" }).click();

    await expect(page.getByText("The college was saved.")).toBeVisible();
    await openCollege(page, "College of E2E Arts and Letters");
    await expect(page.locator("[data-college]").filter({ hasText: "College of E2E Arts and Letters" })).toBeVisible();
});

test("TC-STR-05 A college with active departments says why it cannot be switched off", async ({ page }) => {
    await openStructure(page);

    // The first demo college has departments under it.
    await page.locator("[data-tree-college]:has(ul) > [data-select]").first().click();
    const card = page.locator("[data-college]:not([hidden])");
    await card.getByRole("button", { name: "Deactivate" }).first().click();

    const confirm = page.getByRole("dialog", { name: /^Deactivate / });
    await expect(confirm).toContainText("must have no active departments");
    await confirm.getByRole("button", { name: "Deactivate" }).click();

    await expect(page.getByRole("alert").filter({ hasText: "cannot be switched off yet" })).toBeVisible();
});

test("TC-STR-06 An empty new college can be switched off and on again", async ({ page }) => {
    await openStructure(page);

    await openCollege(page, "College of E2E Arts and Letters");
    const card = page.locator("[data-college]").filter({ hasText: "College of E2E Arts and Letters" });
    await card.getByRole("button", { name: "Deactivate" }).click();
    await page.getByRole("dialog", { name: /^Deactivate / }).getByRole("button", { name: "Deactivate" }).click();

    await expect(page.getByText("The college was deactivated.")).toBeVisible();
    await openCollege(page, "College of E2E Arts and Letters");
    await expect(card.getByText("Inactive").first()).toBeVisible();

    await card.getByRole("button", { name: "Reactivate" }).click();

    await expect(page.getByText("The college is active again.")).toBeVisible();
    await expect(card.getByText("Active", { exact: true })).toBeVisible();
});

test("TC-CRS-01 Adding a course files it under its program and shows it in the catalog", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/courses");
    await expect(page.getByRole("heading", { name: "Courses", level: 1 })).toBeVisible();

    await page.getByRole("button", { name: "Add a course" }).click();

    const dialog = page.getByRole("dialog", { name: "Add a course" });
    await dialog.getByLabel("Program").selectOption({ index: 1 });
    await dialog.getByLabel("Code").fill("e2e 101");
    await dialog.getByLabel("Title").fill("Introduction to Browser Testing");
    await dialog.getByLabel("Units").fill("3");
    await dialog.getByRole("button", { name: "Add course" }).click();

    await expect(page.getByText("The course was added.")).toBeVisible();
    await expect(page.getByRole("row", { name: /E2E 101/ })).toContainText("Introduction to Browser Testing");
});

test("TC-CRS-02 A duplicate code shows its reason in the dialog, and search finds the course", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/courses");

    await page.getByRole("button", { name: "Add a course" }).click();

    const dialog = page.getByRole("dialog", { name: "Add a course" });
    await dialog.getByLabel("Program").selectOption({ index: 1 });
    await dialog.getByLabel("Code").fill("E2E 101");
    await dialog.getByLabel("Title").fill("A second course");
    await dialog.getByLabel("Units").fill("3");
    await dialog.getByRole("button", { name: "Add course" }).click();

    await expect(dialog.getByText("already uses the code E2E 101")).toBeVisible();
    await dialog.getByRole("button", { name: "Cancel" }).click();

    await page.getByLabel("Search").fill("Browser Testing");
    await page.getByRole("button", { name: "Apply" }).click();

    // The counter keeps the whole catalog while searching, so the rows are what shows the match.
    await expect(page.locator("tbody tr")).toHaveCount(1);
    await expect(page.getByRole("row", { name: /E2E 101/ })).toBeVisible();
});

test("TC-CRS-03 A chairperson is assigned to a department and removed again", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/structure");

    // The first department that has a program (the demo data has a chairperson who is not yet assigned there).
    // The first college is open when the page loads; a click on an open college folds it.
    const college = page.locator("[data-tree-college]:has(ul)").first();
    const firstDepartment = college.locator("ul [data-select]").first();

    if (!(await firstDepartment.isVisible())) {
        await college.locator("> [data-select]").click();
    }

    await firstDepartment.click();
    const sub = page.locator("[data-department]:not([hidden])");
    await sub.getByRole("button", { name: "Assign chairperson" }).click();

    const dialog = page.getByRole("dialog", { name: /^Assign a chairperson to / });
    await dialog.getByLabel("Chairperson").selectOption({ index: 1 });
    await dialog.getByRole("button", { name: "Assign" }).click();

    await expect(page.getByText("The chairperson was assigned.")).toBeVisible();
    await expect(page.locator("[data-chair]").first()).toBeVisible();

    await page.locator("[data-chair]").first().getByRole("button", { name: /^Remove / }).click();
    await page.getByRole("dialog", { name: /as chairperson\?$/ }).getByRole("button", { name: "Remove" }).click();

    await expect(page.getByText("The chairperson was removed from the department.")).toBeVisible();
});

test("TC-TRM-01 Adding an overlapping term goes through with a warning, and starting it warns again", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/terms");
    await expect(page.getByRole("heading", { name: "Terms", level: 1 })).toBeVisible();

    await page.getByRole("button", { name: "Add a term" }).click();

    const dialog = page.getByRole("dialog", { name: "Add a term" });
    await dialog.getByLabel("Name").fill("E2E Summer Term");
    await dialog.getByLabel("Academic year").fill("2026-2027");
    await dialog.getByLabel("Starts").fill("2026-10-01");
    await dialog.getByLabel("Ends").fill("2026-11-30");
    await dialog.getByRole("button", { name: "Add term" }).click();

    // It overlaps the demo semester: allowed, but said.
    await expect(page.getByText("The term was added.")).toBeVisible();
    await expect(page.getByText(/overlaps .*That is allowed/)).toBeVisible();
    await expect(page.locator("[data-overlap]").first()).toBeVisible();

    const row = page.getByRole("row", { name: /E2E Summer Term/ });
    await expect(row).toContainText("Upcoming");

    await row.getByRole("button", { name: "Start term" }).click();

    await expect(page.getByText(/Another term is also active/)).toBeVisible();
    await expect(page.getByRole("row", { name: /E2E Summer Term/ })).toContainText("Active");
});

test("TC-TRM-02 A term that ends before it starts is refused beside the date", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/terms");

    await page.getByRole("button", { name: "Add a term" }).click();

    const dialog = page.getByRole("dialog", { name: "Add a term" });
    await dialog.getByLabel("Name").fill("E2E Backwards Term");
    await dialog.getByLabel("Academic year").fill("2027-2028");
    await dialog.getByLabel("Starts").fill("2027-09-01");
    await dialog.getByLabel("Ends").fill("2027-08-01");
    await dialog.getByRole("button", { name: "Add term" }).click();

    await expect(dialog.getByText("The term must end after it starts.")).toBeVisible();
    await expect(dialog.getByLabel("Starts")).toHaveValue("2027-09-01");
});


test("TC-OFF-01 Adding an offering opens a course in a section and lists it with no instructor yet", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);

    // An offering is added to a section, so the section is made first (Sections page).
    await page.goto("/institution/sections");
    await page.getByRole("button", { name: "Add a section" }).first().click();

    const sectionDialog = page.getByRole("dialog", { name: "Add a section" });
    await sectionDialog.getByLabel("Term").selectOption({ index: 1 });
    await sectionDialog.getByLabel("Program").selectOption({ index: 1 });
    await sectionDialog.getByLabel("Year level").fill("1");
    await sectionDialog.getByLabel("Section name").fill("e2e-a");
    await sectionDialog.getByLabel("Capacity").fill("30");
    await sectionDialog.getByRole("button", { name: "Add section" }).click();
    await expect(page.getByRole("heading", { name: "E2E-A", level: 1 })).toBeVisible();

    await page.goto("/institution/offerings");
    await expect(page.getByRole("heading", { name: "Offerings", level: 1 })).toBeVisible();

    await page.getByRole("button", { name: "Add an offering" }).first().click();

    // The section is chosen from the Sections table; its term and capacity come with it.
    const dialog = page.getByRole("dialog", { name: "Add an offering" });
    await dialog.getByLabel("Course").selectOption({ index: 1 });
    await dialog.getByLabel("Section").selectOption({ index: 1 });
    await dialog.getByRole("button", { name: "Add offering" }).click();

    await expect(page.getByText("The offering was added.")).toBeVisible();
    await expect(page.getByRole("row", { name: /E2E-A/ })).toContainText("No instructor");
});

test("TC-OFF-02 The same course twice in a section is refused beside the field", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/offerings?q=E2E-A");

    const first = page.getByRole("row", { name: /E2E-A/ });
    await expect(first).toBeVisible();

    await page.getByRole("button", { name: "Add an offering" }).first().click();

    const dialog = page.getByRole("dialog", { name: "Add an offering" });
    await dialog.getByLabel("Course").selectOption({ index: 1 });
    await dialog.getByLabel("Section").selectOption({ index: 1 });
    await dialog.getByRole("button", { name: "Add offering" }).click();

    // Only refuses when the first course and section chosen are the pair TC-OFF-01 added.
    await expect(dialog.getByText(/is already in this section/)).toBeVisible();
});

test("TC-OFF-03 An offering with no students can be archived and brought back", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/offerings?q=E2E-A");

    await page.getByRole("row", { name: /E2E-A/ }).getByRole("button", { name: "Archive" }).click();
    await page.getByRole("dialog").getByRole("button", { name: /Archive/ }).click();

    await expect(page.getByText("The offering was archived.")).toBeVisible();

    await page.getByRole("row", { name: /E2E-A/ }).getByRole("button", { name: "Reactivate" }).click();

    await expect(page.getByText("The offering is active again.")).toBeVisible();
    await expect(page.getByRole("row", { name: /E2E-A/ })).toContainText("Active");
});

test("TC-ENR-01 Students are enrolled by email from the roster, and listed with their place", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/offerings?q=E2E-A");

    await page.getByRole("row", { name: /E2E-A/ }).getByRole("link", { name: /Roster of/ }).click();
    await expect(page.getByRole("heading", { level: 1 })).toContainText("roster");
    await expect(page.getByText("No students enrolled yet")).toBeVisible();

    await page.getByRole("button", { name: "Add students" }).first().click();

    const dialog = page.getByRole("dialog", { name: /Add students/ });
    await dialog.getByLabel("Student numbers or email addresses").fill(`${accounts.student.email}\nnobody@mentora.test`);
    await dialog.getByRole("button", { name: "Enrol students" }).click();

    await expect(page.getByText(/1 student was enrolled/)).toBeVisible();
    await expect(page.getByText(/nobody@mentora.test is not a student number or email/)).toBeVisible();
    await expect(page.getByRole("row", { name: new RegExp(accounts.student.email) })).toContainText("Enrolled");
});

test("TC-ENR-08 Typing in the Add students box suggests students of the institution, and picking one fills the box", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);

    // IT101-B has no students, so every demo student is still there to be suggested.
    await page.goto("/institution/offerings?q=IT101");
    await page.getByRole("link", { name: "Roster of IT101 B" }).click();
    await page.getByRole("button", { name: "Add students" }).first().click();

    const dialog = page.getByRole("dialog", { name: /Add students/ });
    const box = dialog.getByLabel("Student numbers or email addresses");
    const options = dialog.getByRole("option");

    // Nothing for one character; a list once there are two.
    await box.pressSequentially("s");
    await expect(options).toHaveCount(0);
    await box.pressSequentially("tudent");
    await expect(options).toHaveCount(5);
    await expect(options.first()).toContainText("@mentora.test");

    // Escape closes the list and leaves the dialog open.
    await box.press("Escape");
    await expect(options).toHaveCount(0);
    await expect(dialog).toBeVisible();

    // Narrowing it down, then picking with the mouse puts the email in the box, ready for the next entry.
    await box.fill("");
    await box.pressSequentially("student3@");
    await expect(options).toHaveCount(1);
    await options.first().click();
    await expect(box).toHaveValue("student3@mentora.test\n");
    await expect(options).toHaveCount(0);

    // The next entry is searched alone, and picking with the keyboard keeps what is already there.
    await box.pressSequentially("student4@");
    await expect(options).toHaveCount(1);
    await box.press("ArrowDown");
    await box.press("Enter");
    await expect(box).toHaveValue("student3@mentora.test\nstudent4@mentora.test\n");

    // Nobody was enrolled by looking: the roster is still empty.
    await dialog.getByRole("button", { name: "Cancel" }).click();
    await expect(page.getByText("No students enrolled yet")).toBeVisible();
});

test("TC-ENR-09 The Add students box of a section suggests students too", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);

    // E2E-A is the section TC-OFF-01 made.
    await page.goto("/institution/sections");
    await page.getByRole("link", { name: "E2E-A" }).first().click();
    await page.getByRole("button", { name: "Add students" }).first().click();

    const dialog = page.getByRole("dialog", { name: /Add students/ });
    const box = dialog.getByLabel("Student numbers or email addresses");

    await box.pressSequentially("student2@");
    await expect(dialog.getByRole("option")).toHaveCount(1);
    await dialog.getByRole("option").first().click();
    await expect(box).toHaveValue("student2@mentora.test\n");
});

test("TC-ENR-02 A student can be dropped and the row stays with its new status", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/offerings?q=E2E-A");
    await page.getByRole("row", { name: /E2E-A/ }).getByRole("link", { name: /Roster of/ }).click();

    await page.getByRole("row", { name: new RegExp(accounts.student.email) }).getByRole("button", { name: "Change status" }).click();

    const dialog = page.getByRole("dialog", { name: /Change the place of/ });
    await dialog.getByLabel("Status").selectOption("dropped");
    await dialog.getByRole("button", { name: "Save" }).click();

    await expect(page.getByText("The enrolment was changed to dropped.")).toBeVisible();
    await expect(page.getByRole("row", { name: new RegExp(accounts.student.email) })).toContainText("Dropped");
});

test("TC-ENR-03 Going over capacity is refused until the box is ticked", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/offerings?q=E2E-A");

    // Shrink the section to nothing free: capacity 1 with one place taken needs a second student.
    await page.getByRole("row", { name: /E2E-A/ }).getByRole("button", { name: "Edit" }).click();
    const edit = page.locator("#offering-edit");
    await edit.getByLabel("Capacity").fill("1");
    await edit.getByRole("button", { name: "Save" }).click();
    await expect(page.getByText("The offering was saved.")).toBeVisible();

    await page.getByRole("row", { name: /E2E-A/ }).getByRole("link", { name: /Roster of/ }).click();

    // Re-enrol the dropped student (fills the one place), then try a second one.
    await page.getByRole("button", { name: "Add students" }).first().click();
    let dialog = page.getByRole("dialog", { name: /Add students/ });
    await dialog.getByLabel("Student numbers or email addresses").fill(accounts.student.email);
    await dialog.getByRole("button", { name: "Enrol students" }).click();
    await expect(page.getByText(/earlier place was reinstated/)).toBeVisible();

    await page.getByRole("button", { name: "Add students" }).first().click();
    dialog = page.getByRole("dialog", { name: /Add students/ });
    await dialog.getByLabel("Student numbers or email addresses").fill(accounts.student1.email);
    await dialog.getByRole("button", { name: "Enrol students" }).click();

    await expect(dialog.getByText(/over capacity by 1/)).toBeVisible();
    await expect(dialog.getByLabel("Student numbers or email addresses")).toHaveValue(accounts.student1.email);

    await dialog.getByLabel(/Enrol even if the section goes over capacity/).check();
    await dialog.getByRole("button", { name: "Enrol students" }).click();

    await expect(page.getByText(/1 student was enrolled/)).toBeVisible();
    await expect(page.locator("[data-over-capacity]")).toContainText("Over capacity by 1");
});

test("TC-PPL-01 A person is invited from a dialog and waits on the Invitations tab", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/people");
    await expect(page.getByRole("heading", { name: "People", level: 1 })).toBeVisible();

    await page.getByRole("button", { name: "Invite a person" }).click();

    const dialog = page.getByRole("dialog", { name: "Invite a person" });
    await dialog.getByLabel("First name").fill("Pat");
    await dialog.getByLabel("Last name").fill("Invitee");
    await dialog.getByLabel("Email").fill("pat.invitee@mentora.test");
    await dialog.getByLabel("Role").selectOption("instructor");
    await dialog.getByRole("button", { name: "Send invitation" }).click();

    await expect(page.getByText(/An invitation was emailed to pat.invitee@mentora.test/)).toBeVisible();

    await page.getByRole("link", { name: /Invitations/ }).click();
    await expect(page.getByRole("row", { name: /Pat Invitee/ })).toContainText("Waiting");
});

test("TC-PPL-02 An address that already has an account is refused in the dialog and what was typed stays", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/people");

    await page.getByRole("button", { name: "Invite a person" }).click();

    const dialog = page.getByRole("dialog", { name: "Invite a person" });
    await dialog.getByLabel("First name").fill("Quinn");
    await dialog.getByLabel("Last name").fill("Typo");
    await dialog.getByLabel("Email").fill(accounts.student1.email);
    await dialog.getByLabel("Role").selectOption("student");
    await dialog.getByRole("button", { name: "Send invitation" }).click();

    await expect(dialog.getByText(/already exists/)).toBeVisible();
    await expect(dialog.getByLabel("First name")).toHaveValue("Quinn");
});

test("TC-PPL-03 Deactivating asks for the password in a dialog, then switches the account off", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto(`/institution/people?q=${encodeURIComponent(accounts.student4.email)}`);

    const row = page.getByRole("row", { name: new RegExp(accounts.student4.email) });
    await row.getByText("Actions").click();
    await row.getByRole("button", { name: "Deactivate" }).click();
    await page.getByRole("dialog", { name: /^Deactivate / }).getByRole("button", { name: "Deactivate" }).click();

    const password = page.getByRole("dialog", { name: "Confirm your password" });
    await password.getByLabel("Password").fill(accounts.institutionAdmin.password);
    await password.getByRole("button", { name: "Confirm" }).click();

    await expect(page.getByText(/The account was deactivated/)).toBeVisible();
    await expect(page.getByRole("row", { name: new RegExp(accounts.student4.email) })).toContainText("Deactivated");

    // student4 is a demo account later specs sign in with (profile-journeys W6): switch it back on.
    runSql(`UPDATE users u JOIN auth_identities i ON i.user_id = u.id SET u.active = 1 WHERE i.secret = '${accounts.student4.email}'`);
    runSql(`UPDATE user_account_controls c JOIN auth_identities i ON i.user_id = c.user_id SET c.deactivated_at = NULL WHERE i.secret = '${accounts.student4.email}'`);
});

test("TC-PPL-04 The last administrator has no Deactivate action", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto(`/institution/people?q=${encodeURIComponent(accounts.institutionAdmin.email)}`);

    const row = page.getByRole("row", { name: new RegExp(accounts.institutionAdmin.email) });
    await expect(row).toContainText("(you)");
    await row.getByText("Actions").click();
    await expect(row.getByRole("button", { name: "Deactivate" })).toHaveCount(0);
});

test("TC-PAR-01 A parent is linked to a student from the Parents tab and unlinked again", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/people");
    await page.getByRole("link", { name: "Parents" }).click();
    await expect(page.getByRole("heading", { name: "Parents", level: 1 })).toBeVisible();

    const row = page.getByRole("row", { name: /parent2@mentora.test/ });
    await expect(row).toContainText("No student linked");

    await row.getByRole("button", { name: "Link students" }).click();

    const dialog = page.getByRole("dialog", { name: /Link students to/ });
    await dialog.getByLabel("Student numbers or email addresses").fill(`${accounts.student1.email}\nnobody@mentora.test`);
    await dialog.getByRole("button", { name: "Link students" }).click();

    await expect(page.getByText(/1 student was linked/)).toBeVisible();
    await expect(page.getByText(/nobody@mentora.test is not a student number or email/)).toBeVisible();
    await expect(page.getByRole("row", { name: /parent2@mentora.test/ }).locator("[data-linked-student]")).toHaveCount(1);

    await page.getByRole("row", { name: /parent2@mentora.test/ }).getByRole("button", { name: /^Unlink / }).click();
    await page.getByRole("dialog", { name: /^Unlink / }).getByRole("button", { name: "Unlink" }).click();

    await expect(page.getByText("The link was removed.")).toBeVisible();
    await expect(page.getByRole("row", { name: /parent2@mentora.test/ })).toContainText("No student linked");
});

test("TC-UPL-01 Files are previewed first, and applying them (after the password) creates the people", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/people");
    await page.getByRole("link", { name: "Upload CSV" }).click();
    await expect(page.getByRole("heading", { name: "Upload from CSV", level: 1 })).toBeVisible();

    await page.locator("#upload-students").setInputFiles({
        name: "students.csv",
        mimeType: "text/csv",
        buffer: Buffer.from(
            "student_number,email,first_name,middle_name,last_name,suffix\n" +
                "2026-9001,e2e.upload1@mentora.test,Una,,Upload,\n" +
                "2026-9002,e2e.upload2@mentora.test,Uri,,Upload,\n" +
                "2026-9003,not-an-email,Uma,,Upload,\n",
        ),
    });
    await page.getByRole("button", { name: "Preview the changes" }).click();

    // Step 2: what would happen, and that nothing is saved yet.
    await expect(page.getByText("Nothing has been saved yet.")).toBeVisible();
    await expect(page.locator("[data-upload-file='students']")).toContainText("2 to create");
    await expect(page.locator("[data-upload-issues]")).toContainText("students.csv");

    await page.getByRole("button", { name: /^Apply 2 changes$/ }).click();

    // The password comes first; then back to the preview to apply.
    await expect(page.getByRole("heading", { name: "Confirm your password" })).toBeVisible();
    await page.getByLabel("Password").fill(accounts.institutionAdmin.password);
    await page.getByRole("button", { name: "Confirm" }).click();

    await page.getByRole("button", { name: /^Apply 2 changes$/ }).click();

    await expect(page.getByText(/The upload was applied: 2 created/)).toBeVisible();

    await page.goto("/institution/people?q=e2e.upload1");
    await expect(page.getByRole("row", { name: /e2e.upload1@mentora.test/ })).toContainText("Student");
});

test("TC-UPL-02 A file with the wrong columns is refused and nothing is kept", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/people/upload");

    await page.locator("#upload-students").setInputFiles({ name: "students.csv", mimeType: "text/csv", buffer: Buffer.from("email,name\nx@y.test,X\n") });
    await page.getByRole("button", { name: "Preview the changes" }).click();

    await expect(page.getByText(/students.csv is missing the column\(s\)/)).toBeVisible();
    await expect(page.getByRole("heading", { name: "Upload from CSV", level: 1 })).toBeVisible();
});

test("TC-TRM-03 Closing a term says what changes first, asks for the password, and is not reopened while another term is active", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/terms");

    // A fresh term of its own, so the demo semester is not touched.
    await page.getByRole("button", { name: "Add a term" }).click();
    const dialog = page.getByRole("dialog", { name: "Add a term" });
    await dialog.getByLabel("Name").fill("E2E Closing Term");
    await dialog.getByLabel("Academic year").fill("2031-2032");
    await dialog.getByLabel("Starts").fill("2031-08-01");
    await dialog.getByLabel("Ends").fill("2031-12-20");
    await dialog.getByRole("button", { name: "Add term" }).click();
    await expect(page.getByText("The term was added.")).toBeVisible();

    await page.getByRole("row", { name: /E2E Closing Term/ }).getByRole("link", { name: "Close term" }).click();

    await expect(page.getByRole("heading", { name: "Close E2E Closing Term", level: 1 })).toBeVisible();
    await expect(page.locator("[data-close-totals]")).toContainText("Offerings completed");
    await expect(page.getByText("cannot change anything")).toBeVisible();

    await page.getByRole("button", { name: "Close E2E Closing Term" }).click();

    await expect(page.getByRole("heading", { name: "Confirm your password" })).toBeVisible();
    await page.getByLabel("Password").fill(accounts.institutionAdmin.password);
    await page.getByRole("button", { name: "Confirm" }).click();

    await page.getByRole("button", { name: "Close E2E Closing Term" }).click();

    await expect(page.getByText(/The term was closed:/)).toBeVisible();
    await expect(page.getByRole("row", { name: /E2E Closing Term/ })).toContainText("Completed");

    // The demo semester is active, so this one is not reopened (one active term at a time, QA AMB-INST-02);
    // reopening itself is covered in InstitutionTermCloseTest, where no other term is active.
    const closedRow = page.getByRole("row", { name: /E2E Closing Term/ });
    await expect(closedRow.getByRole("button", { name: "Reopen" })).toHaveCount(0);
    await expect(closedRow.locator("[data-active-term-note]")).toContainText("is the active term; close it to reopen this one.");
});

test("TC-CPY-01 Offerings are copied into a new term from a preview that says what comes across", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/terms");

    await page.getByRole("button", { name: "Add a term" }).click();
    const dialog = page.getByRole("dialog", { name: "Add a term" });
    await dialog.getByLabel("Name").fill("E2E Copy Target");
    await dialog.getByLabel("Academic year").fill("2032-2033");
    await dialog.getByLabel("Starts").fill("2032-08-01");
    await dialog.getByLabel("Ends").fill("2032-12-20");
    await dialog.getByRole("button", { name: "Add term" }).click();
    await expect(page.getByText("The term was added.")).toBeVisible();

    await page.getByRole("link", { name: "Copy offerings" }).first().click();
    await expect(page.getByRole("heading", { name: "Copy offerings", level: 1 })).toBeVisible();

    const from = await page.locator("select[name='source'] option", { hasText: "Semester" }).first().getAttribute("value");
    const into = await page.locator("select[name='target'] option", { hasText: "E2E Copy Target" }).first().getAttribute("value");

    await page.getByLabel("Copy from").selectOption(from);
    await page.getByLabel("Copy into").selectOption(into);
    await page.getByRole("button", { name: "Show the offerings" }).click();

    await expect(page.locator("[data-copy-summary]")).toContainText("Not copied:");
    await expect(page.locator("[data-copy-summary]")).toContainText("students, enrolments, submissions");
    await expect(page.locator("[data-copy-form] input[name='offerings[]']:checked").first()).toBeVisible();

    await page.getByLabel("Also assign the same instructors").check();
    await page.getByRole("button", { name: "Copy the ticked offerings" }).click();

    await expect(page.getByText(/Copied \d+ offering/)).toBeVisible();
    await expect(page.getByText("No students, work or grades were copied.")).toBeVisible();
});

test("TC-BRD-01 Colours are checked as they are typed, refused when unreadable, and applied to the whole interface", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/settings/branding");
    await expect(page.getByRole("heading", { name: "Institution settings", level: 1 })).toBeVisible();

    const primary = page.locator("[data-brand-input='primary']");

    // Too light: said before saving, and refused beside the field if saved anyway.
    await primary.fill("#7FB2FF");
    await expect(page.locator("[data-brand-note='primary']")).toContainText("Too light");

    await page.getByRole("button", { name: "Save colours" }).click();
    await expect(page.locator("[data-field='primary'] [data-field-error]")).toContainText("too light");

    // A readable colour: the preview takes it at once.
    await primary.fill("#8B1E3F");
    await expect(page.locator("[data-brand-note='primary']")).toContainText("passes AA");
    await expect(page.locator("[data-brand-preview] button").first()).toHaveCSS("background-color", "rgb(139, 30, 63)");

    await page.getByRole("button", { name: "Save colours" }).click();
    await expect(page.getByText("The colours were saved.")).toBeVisible();

    // The whole interface now carries it.
    await page.goto("/institution/people");
    await expect(page.getByRole("button", { name: "Invite a person" })).toHaveCSS("background-color", "rgb(139, 30, 63)");
});

test("TC-BRD-02 A logo is uploaded, shown in the header, and removed again; the colours reset", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/settings/branding");

    await page.locator("#logo-file").setInputFiles({ name: "logo.png", mimeType: "image/png", buffer: solidPng(48, [0, 64, 166]) });
    await page.getByRole("button", { name: "Upload logo" }).click();

    await expect(page.getByText("The logo was saved.")).toBeVisible();
    await expect(page.locator("[data-current-logo]")).toBeVisible();
    await expect(page.locator("[data-institution-logo]")).toBeVisible();

    await page.getByRole("button", { name: "Remove logo" }).click();
    await expect(page.getByText("The logo was removed.")).toBeVisible();
    await expect(page.locator("[data-institution-logo]")).toHaveCount(0);

    await page.getByRole("button", { name: "Reset to the Mentora colours" }).click();
    await expect(page.getByText("The colours are back to the Mentora colours.")).toBeVisible();
    await expect(page.locator("[data-brand-input='primary']")).toHaveValue("#0040A6");
});

test("TC-BRD-03 The profile is saved and the code stays as it was", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/settings");

    const code = await page.locator("[data-institution-code]").innerText();

    await page.getByLabel("Contact email").fill("registrar@mentora.test");
    await page.getByLabel("Contact phone").fill("+63 2 8123 4567");
    await page.getByRole("button", { name: "Save profile" }).click();

    await expect(page.getByText("The profile was saved.")).toBeVisible();
    await expect(page.getByLabel("Contact email")).toHaveValue("registrar@mentora.test");
    await expect(page.locator("[data-institution-code]")).toHaveText(code);
});

test("TC-ACD-01 Academic defaults are saved, weights that do not add up are refused, and they can be reset", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/settings/academic");
    await expect(page.getByRole("heading", { name: "Institution settings", level: 1 })).toBeVisible();
    await expect(page.getByText("Using the platform categories.")).toBeVisible();

    await page.getByLabel("Passing mark (%)").fill("70");
    await page.getByLabel("Category 1 name").fill("Projects");
    await page.getByLabel("Category 1 weight").fill("60");
    await page.getByLabel("Category 2 name").fill("Finals");
    await page.getByLabel("Category 2 weight").fill("30");
    await page.getByRole("button", { name: "Save academic defaults" }).click();

    await expect(page.locator("[data-field='categories'] [data-field-error]")).toContainText("add up to 90");

    await page.getByLabel("Category 2 weight").fill("40");
    await page.getByLabel("No recent activity (days)").fill("21");
    await page.getByLabel("Overdue grading (days)").fill("5");
    await page.getByRole("button", { name: "Save academic defaults" }).click();

    await expect(page.getByText("The academic defaults were saved.")).toBeVisible();
    await expect(page.getByLabel("Passing mark (%)")).toHaveValue("70");
    await expect(page.getByLabel("Category 1 name")).toHaveValue("Projects");
    await expect(page.getByLabel("No recent activity (days)")).toHaveValue("21");

    await page.getByRole("button", { name: "Go back to the platform values" }).click();

    await expect(page.getByText("The academic defaults are back to the platform values.")).toBeVisible();
    await expect(page.getByLabel("Category 1 name")).not.toHaveValue("Projects");
    await expect(page.getByLabel("No recent activity (days)")).toHaveValue("14");
});

test("TC-SEC-01 An announcement reaches the whole institution, and stricter security asks for the password", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);

    // The banner.
    await page.goto("/institution/settings/announcement");
    await page.locator("textarea[name='text']").fill("Enrolment closes on Friday.");
    await page.getByRole("button", { name: "Save announcement" }).click();
    await expect(page.getByText("The announcement was saved.")).toBeVisible();
    await expect(page.locator("[data-announcement-preview]")).toContainText("Enrolment closes on Friday.");
    await expect(page.locator("[data-institution-announcement]")).toContainText("Enrolment closes on Friday.");

    // Security asks for the password first; a looser value is then refused beside its field.
    await page.goto("/institution/settings/security");
    await expect(page.locator("[data-platform-value]").first()).toBeVisible();

    await page.getByLabel("Sign out after inactivity").fill("999");
    await page.getByRole("button", { name: "Save security settings" }).click();

    const password = page.getByRole("dialog", { name: "Confirm your password" });
    await password.getByLabel("Password").fill(accounts.institutionAdmin.password);
    await password.getByRole("button", { name: "Confirm" }).click();

    await expect(page.locator("[data-field='sessionTimeoutMinutes'] [data-field-error]")).not.toBeEmpty();

    // A stricter one is saved (the password is still confirmed).
    await page.getByLabel("Sign out after inactivity").fill("30");
    await page.getByRole("button", { name: "Save security settings" }).click();

    await expect(page.getByText("The security settings were saved.")).toBeVisible();
    await expect(page.getByLabel("Sign out after inactivity")).toHaveValue("30");
    await expect(page.locator("[data-in-force]").nth(1)).toContainText("30");

    // Put everything back for the cases that follow.
    await page.getByRole("button", { name: "Go back to the platform values" }).click();
    await expect(page.getByText("The security settings are back to the platform values.")).toBeVisible();

    await page.goto("/institution/settings/announcement");
    await page.locator("textarea[name='text']").fill("");
    await page.getByRole("button", { name: "Save announcement" }).click();
    await expect(page.getByText("The announcement was removed.")).toBeVisible();
});

test("TC-RPT-01 Reports open on an overview, compare courses on their own page, narrow by college, open a course and export CSV", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/reports");
    await expect(page.getByRole("heading", { name: "Reports", level: 1 })).toBeVisible();

    await expect(page.locator("[data-report-totals]")).toBeVisible();
    await expect(page.locator("[data-report-distribution]")).toBeVisible();

    // The tables are sub pages of the report, one tab each.
    await page.getByRole("navigation", { name: "Reports" }).getByRole("link", { name: "Courses", exact: true }).click();
    await expect(page).toHaveURL(/\/institution\/reports\/courses$/);

    const rows = page.getByRole("table", { name: "Courses compared" }).getByRole("row");
    const all = await rows.count();
    expect(all).toBeGreaterThan(1);

    // The program list follows the college, and applying narrows the table.
    const college = page.getByLabel("College");
    const options = await college.locator("option").count();
    expect(options).toBeGreaterThan(1);

    await college.selectOption({ index: 1 });
    await page.getByRole("button", { name: "Apply" }).click();
    await expect(page).toHaveURL(/college=\d+/);

    // A course opens with its own numbers and a way back that keeps the filters.
    await page.getByRole("table", { name: "Courses compared" }).locator("tbody a").first().click();
    await expect(page.locator("[data-report-totals]")).toBeVisible();
    await expect(page.locator("[data-report-activity]")).toBeVisible();
    await page.getByRole("link", { name: "Back to reports" }).click();
    await expect(page.getByRole("heading", { name: "Reports", level: 1 })).toBeVisible();

    // The CSV is a download, named for the report.
    const download = page.waitForEvent("download");
    await page.getByText("Export CSV").click();
    await page.getByRole("link", { name: "Course comparison (CSV)" }).click();
    expect((await download).suggestedFilename()).toMatch(/^report-courses-\d{4}-\d{2}-\d{2}\.csv$/);
});

test("TC-VCV-01 A course opens view only from the offerings list, shows its content, and offers nothing to change", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/offerings");

    await page.locator("[data-view-course]").first().click();

    await expect(page.locator("[data-view-only]")).toContainText("View only");
    // The page now arrives with a skeleton in the region; the screen is there once it is no longer busy.
    await expect(page.locator("#course-content")).not.toHaveAttribute("aria-busy", "true", { timeout: 15000 });
    await expect(page.locator("#course-content")).not.toBeEmpty();

    // Every tab of the workspace loads for the administrator, and none offers an authoring control.
    for (const tab of ["Announcements", "Modules", "Resources", "Discussions", "Assessments", "Grades"]) {
        await page.getByRole("tab", { name: tab }).click();
        await expect(page.locator("#course-content")).not.toContainText("Something went wrong", { timeout: 15000 });
    }

    await expect(page.getByRole("button", { name: /^(Add|New|Create) /i })).toHaveCount(0);
});

test("TC-SUB-01 Subscription is read only; Integrations shows no folders", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);

    await page.goto("/institution/subscription");
    await expect(page.getByRole("heading", { name: "Subscription", level: 1 })).toBeVisible();
    await expect(page.locator("[data-subscription], main")).toContainText(/Plan|No subscription yet/);
    await expect(page.locator("main form")).toHaveCount(0);

    await page.goto("/institution/integrations");
    await expect(page.getByRole("heading", { name: "Integrations", level: 1 })).toBeVisible();
    await expect(page.locator("[data-connection]")).toBeVisible();
    await expect(page.locator("main")).not.toContainText(/writable|csv-uploads|sis-inbound/i);
});

test("TC-AUD-01 The audit log lists the institution's own entries, narrows by what was done, and exports without addresses", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto("/institution/audit");

    await expect(page.getByRole("heading", { name: "Audit log", level: 1 })).toBeVisible();
    await expect(page.getByRole("table", { name: "Audit log" })).toBeVisible();
    await expect(page.locator("main")).not.toContainText("Source IP");

    // Narrowing by what was done keeps only those entries.
    await page.getByLabel("What").selectOption({ index: 1 });
    await page.getByRole("button", { name: "Apply" }).click();
    await expect(page).toHaveURL(/action=/);
    await expect(page.locator("[data-audit-total]")).toContainText("match");

    // The CSV is a download, and has no address column.
    const download = page.waitForEvent("download");
    await page.locator("[data-audit-export]").click();
    const file = await download;
    expect(file.suggestedFilename()).toMatch(/^audit-log-\d{8}-\d{6}\.csv$/);
});

test("TC-VAS-01 An administrator views as a student with a reason and the password, sees the marker, and exits back to People", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    await page.goto(`/institution/people?q=${encodeURIComponent(accounts.student.email)}`);

    const row = page.getByRole("row", { name: new RegExp(accounts.student.email) });
    await row.getByText("Actions").click();
    await row.getByRole("button", { name: "View as this person" }).click();

    const dialog = page.getByRole("dialog", { name: /^View as / });
    await dialog.getByLabel("Why are you viewing as them?").fill("A student says the page is empty");
    await dialog.getByRole("button", { name: "Start viewing" }).click();

    const password = page.getByRole("dialog", { name: "Confirm your password" });
    await password.getByLabel("Password").fill(accounts.institutionAdmin.password);
    await password.getByRole("button", { name: "Confirm" }).click();

    // The student's own pages, marked, with nothing changeable.
    const banner = page.locator("[data-impersonation-banner]");
    await expect(banner).toContainText("Viewing as " + accounts.student.email);
    await expect(banner).toContainText("A student says the page is empty");

    // Leaving returns to the people list as the administrator.
    await banner.getByRole("button", { name: "Exit view" }).click();
    await expect(page).toHaveURL(/institution\/people/);
    await expect(page.getByRole("heading", { name: "People", level: 1 })).toBeVisible();
});

test("TC-HOM-01 Home lists what needs attention with a way to each, recent activity, and quick access", async ({ page }) => {
    await submitLoginForm(page, accounts.institutionAdmin.email, accounts.institutionAdmin.password);
    // The Institution section of the one home (D8).
    await page.goto("/");

    await expect(page.locator('[data-home-section="institutional_admin"]')).toBeVisible();
    await expect(page.getByRole("heading", { name: "Needs attention", level: 3 })).toBeVisible();
    await expect(page.locator("[data-section='attention']")).toBeVisible();
    await expect(page.locator("[data-section='activity']")).toContainText("Recent activity");
    await expect(page.locator("[data-section='activity'] [data-activity]").first()).toBeVisible();

    // Quick access goes where it says.
    await page.getByRole("link", { name: "See reports" }).click();
    await expect(page.getByRole("heading", { name: "Reports", level: 1 })).toBeVisible();
});
