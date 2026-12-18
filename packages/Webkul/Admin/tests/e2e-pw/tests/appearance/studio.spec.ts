import { expect, test } from "../../setup";
import { SectionsPage } from "../../pages/admin/appearance/SectionsPage";

test("should isolate a mobile field style in the protected appearance preview", async ({
    adminPage,
}) => {
    const sections = new SectionsPage(adminPage);
    await sections.open();

    const preview = adminPage.frameLocator("iframe");
    const editor = adminPage.locator(".studio");
    const email = preview.locator('input[name="email"]').first();
    const password = preview.locator('input[name="password"]').first();

    await expect(
        adminPage.getByRole("button", { name: "Discard", exact: true }),
    ).toHaveCount(0);
    await adminPage
        .getByRole("button", { name: "Advanced", exact: true })
        .click();
    const status = editor.locator("[data-studio-status]");
    await status.check();
    await expect(editor.locator("[data-add=text]")).toBeEnabled();
    const picker = adminPage.locator("#studio-page");
    await expect(adminPage.getByRole("button", { name: /404/ })).toHaveCount(0);
    await expect(
        picker.locator('option[value="/appearance-preview/not-found"]'),
    ).toHaveCount(1);
    await picker.selectOption("/customer/login");
    await expect(preview.locator("#main")).toHaveAttribute(
        "data-studio-ready",
        "true",
    );
    await expect(email).toBeVisible();
    await email.click({ force: true });
    await expect(editor.locator("[data-prop=hidden]")).toHaveCount(0);
    await expect(editor.locator("[data-prop=border-radius]")).toBeVisible();
    const radius = (input: typeof email) =>
        input.evaluate((element) => getComputedStyle(element).borderRadius);
    const original = await radius(email);

    await editor.getByRole("button", { name: "Mobile", exact: true }).click();
    await expect.poll(() => email.evaluate(() => innerWidth)).toBe(390);
    const sibling = await radius(password);
    const control = editor.locator("[data-prop=border-radius]");
    await control.fill("17");
    await control.blur();
    await expect(email).toHaveCSS("border-radius", "17px");
    await expect(password).toHaveCSS("border-radius", sibling);
    await editor.getByRole("button", { name: "Desktop", exact: true }).click();
    await expect(email).toHaveCSS("border-radius", original);
    await editor.getByRole("button", { name: "Layers", exact: true }).click();
    await expect(editor.locator("select[size]")).toBeVisible();
    await sections.discardAll();
});
