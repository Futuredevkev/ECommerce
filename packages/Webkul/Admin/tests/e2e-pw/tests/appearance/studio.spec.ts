import { expect, test } from "../../setup";
import { SectionsPage } from "../../pages/admin/appearance/SectionsPage";

test("should save, publish and restore independent login field styles across devices", async ({
    adminPage,
    shopPage,
}) => {
    const sections = new SectionsPage(adminPage);
    await sections.open();

    const liveEmail = shopPage.locator('#main input[name="email"]').first();
    const livePassword = shopPage
        .locator('#main input[name="password"]')
        .first();
    const readLive = async (width: number) => {
        await shopPage.setViewportSize({ width, height: 900 });
        await shopPage.goto("customer/login");
        await expect(liveEmail).toBeVisible();
        return Promise.all([liveEmail, livePassword].map(radius));
    };
    const radius = (input: typeof liveEmail) =>
        input.evaluate((element) => getComputedStyle(element).borderRadius);
    const desktop = await readLive(1440);
    const mobile = await readLive(390);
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
    const original = await radius(email);

    await editor.getByRole("button", { name: "Mobile", exact: true }).click();
    await expect.poll(() => email.evaluate(() => innerWidth)).toBe(390);
    const sibling = await radius(password);
    const control = editor.locator("[data-prop=border-radius]");
    const edit = async (value: string, height: number) => {
        const frame = adminPage.locator("iframe");
        const previous = await frame.getAttribute("style");
        await control.fill(value);
        await adminPage.setViewportSize({ width: 1440, height });
        await expect.poll(() => frame.getAttribute("style")).not.toBe(previous);
        expect(await control.inputValue()).toBe(value);
        const saved = adminPage.waitForResponse(
            (response) =>
                response.request().method() === "POST" &&
                /\/sections\/\d+\/draft\?/.test(response.url()),
        );
        await control.blur();
        expect((await saved).ok()).toBeTruthy();
        await expect(email).toHaveCSS("border-radius", value + "px");
    };
    const mobileValue = mobile[0] === "17px" ? "18" : "17";
    const desktopValue = desktop[0] === "23px" ? "24" : "23";
    await edit(mobileValue, 952);
    await expect(password).toHaveCSS("border-radius", sibling);
    await editor.getByRole("button", { name: "Desktop", exact: true }).click();
    await expect(email).toHaveCSS("border-radius", original);
    await edit(desktopValue, 850);
    await editor.getByRole("button", { name: "Layers", exact: true }).click();
    await expect(editor.locator("select[size]")).toBeVisible();
    expect(await readLive(390)).toEqual(mobile);
    expect(await readLive(1440)).toEqual(desktop);
    await adminPage.reload();
    await sections.publishAll();
    try {
        expect(await readLive(390)).toEqual([mobileValue + "px", mobile[1]]);
        expect(await readLive(1440)).toEqual([desktopValue + "px", desktop[1]]);
    } finally {
        await sections.restorePreviousDesign();
    }
    expect(await readLive(390)).toEqual(mobile);
    expect(await readLive(1440)).toEqual(desktop);
});
