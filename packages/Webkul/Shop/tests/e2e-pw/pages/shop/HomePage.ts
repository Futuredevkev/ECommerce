import { expect, Page } from "@playwright/test";
import { BasePage } from "../BasePage";

export class HomePage extends BasePage {
    constructor(page: Page) {
        super(page);
    }

    private get newsletterEmailInput() {
        return this.page.getByRole("textbox", { name: "Email" });
    }

    private get subscribeButton() {
        return this.page.getByRole("button", { name: "Subscribe" });
    }

    async open(): Promise<void> {
        await this.visit("");

        await expect(this.subscribeButton).toBeVisible();
    }

    async expectReadablePageStart(
        path: string,
        headingLevel: number,
    ): Promise<void> {
        await this.visit(path);

        const main = this.page.getByRole("main");
        const title = main
            .getByRole("heading", { level: headingLevel })
            .first();
        const newsletter = this.page
            .getByRole("contentinfo")
            .locator("#storefront-newsletter-title");

        await expect(title).toBeVisible();
        await expect(newsletter).toBeVisible();
        await expect
            .poll(() =>
                title.evaluate((element) => {
                    const region = element.closest("main")!;
                    return (
                        element.getBoundingClientRect().top -
                        region.getBoundingClientRect().top
                    );
                }),
            )
            .toBeGreaterThanOrEqual(24);
        await expect
            .poll(() =>
                newsletter.evaluate((element) => {
                    const style = getComputedStyle(element);
                    return (
                        parseFloat(style.lineHeight) /
                        parseFloat(style.fontSize)
                    );
                }),
            )
            .toBeLessThanOrEqual(1.3);
    }

    async subscribeToNewsletter(email: string): Promise<void> {
        await this.open();
        await this.newsletterEmailInput.fill(email);
        await this.waitForBackgroundRequestsToSettle();
        await this.subscribeButton.click();
    }

    async expectSubscriptionMessage(expectedMessage: string): Promise<void> {
        await expect(
            this.page
                .getByRole("paragraph")
                .filter({ hasText: expectedMessage }),
        ).toBeVisible();
    }
}
