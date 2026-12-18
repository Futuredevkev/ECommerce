import { expect, type Page } from "@playwright/test";
import { BasePage } from "../../BasePage";

export class ThemeGalleryPage extends BasePage {
    constructor(page: Page) {
        super(page);
    }

    private group(heading: string) {
        return this.page.getByText(heading, { exact: true }).locator("../..");
    }

    async open(): Promise<void> {
        await this.visit("admin/appearance/themes");

        await expect(
            this.page.getByText("My Themes", { exact: true }),
        ).toBeVisible();
    }

    async expectCoverToFillPreview(template: string): Promise<void> {
        await this.visit("admin/appearance/themes");

        const preview = this.page.waitForEvent("popup");
        const card = this.page.locator(`[data-design="${template}"]`);
        await card.locator('a[href*="template="]').click();
        const demo = await preview;

        try {
            const cover = demo.locator('[data-mode="overlay"]');
            const image = cover.locator("img");

            await expect(image).toBeVisible();
            await image.evaluate((element: HTMLImageElement) =>
                element.decode(),
            );

            for (const width of [1440, 390]) {
                await demo.setViewportSize({ width, height: 900 });
                const [frame, photo] = await cover.evaluate((section) => {
                    const img = section.querySelector("img");

                    if (!img) {
                        throw new Error("Missing cover image");
                    }

                    return [section, img].map((node) =>
                        node.getBoundingClientRect().toJSON(),
                    );
                });

                expect(photo).toEqual(frame);
            }
        } finally {
            await demo.close();
        }
    }

    async expectThemesGroupedByInstallState(): Promise<void> {
        await this.open();

        const installed = this.group("My Themes");

        await expect(installed).toBeVisible();

        await expect(
            this.page.getByText("Buy Themes", { exact: true }),
        ).toHaveCount(0);

        await expect(
            installed.getByRole("link", { name: "Customize" }).first(),
        ).toBeVisible();

        await expect(
            installed.getByRole("link", { name: /Preview · / }),
        ).toHaveCount(await installed.locator("[data-design]").count());

        await expect(
            installed.locator('[data-design="default"]').getByRole("link", {
                name: /Preview · /,
            }),
        ).toBeVisible();

        await expect(
            installed.getByRole("link", { name: "View & Buy" }),
        ).toHaveCount(0);
    }
}
