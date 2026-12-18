import { expect, type Locator, type Page } from "@playwright/test";
import type { MediaFile } from "@shared/media-files";
import { BasePage } from "../../BasePage";

export class SectionsPage extends BasePage {
    constructor(page: Page) {
        super(page);
    }

    private get createSectionButton() {
        return this.page.getByTitle("Create Section");
    }

    private get createForm() {
        return this.page.locator("#section-create-form");
    }

    private get saveSectionButton() {
        return this.page.getByRole("button", { name: "Save Section" });
    }

    private get closeDrawerButton() {
        return this.page.locator("div.fixed div.absolute > span.icon-cross");
    }

    private get agreeButton() {
        return this.page.getByRole("button", { name: "Agree", exact: true });
    }

    private get publishAllButton() {
        return this.page.getByRole("button", { name: /^Publish \(\d+\)$/ });
    }

    private get discardAllButton() {
        return this.page.getByRole("button", { name: "Discard", exact: true });
    }

    private get sectionRows() {
        return this.page.locator("div[data-draggable]");
    }

    private get sectionNames() {
        return this.sectionRows.locator("span.truncate.font-medium");
    }

    private typeTile(label: string) {
        return this.createForm
            .locator("span")
            .filter({ hasText: new RegExp(`^${label}$`) });
    }

    private sectionRow(name: string): Locator {
        return this.sectionRows.filter({
            has: this.page.locator("span.truncate.font-medium", {
                hasText: new RegExp(`^\\s*${name}\\s*$`),
            }),
        });
    }

    private sectionName(name: string) {
        return this.sectionRow(name).locator("span.truncate.font-medium");
    }

    private unsavedMarker(name: string) {
        return this.sectionRow(name).locator("span.icon-dot");
    }

    private statusToggle(name: string) {
        return this.sectionRow(name).locator("button.relative");
    }

    private dragHandle(name: string) {
        return this.sectionRow(name).locator("span.section-handle");
    }

    private get addSlideButton() {
        return this.page.getByRole("button", { name: "Add Slider" });
    }

    private get slideImageInput() {
        return this.page.locator('input[type="file"][accept="image/*"]');
    }

    private get slideImagePreview() {
        return this.slideImageInput.locator(
            "xpath=ancestor::label/preceding-sibling::img",
        );
    }

    private get htmlMediaInput() {
        return this.page.locator(
            'input[type="file"][accept="image/*,video/*"]',
        );
    }

    private get htmlEditor() {
        return this.page
            .locator("p")
            .filter({ hasText: /^HTML$/ })
            .locator("xpath=following-sibling::*[1]");
    }

    private field(label: string) {
        return this.page.getByRole("textbox", { name: label, exact: true });
    }

    private readHtml(): Promise<string> {
        return this.htmlEditor.evaluate((editor) => {
            const codeMirror = editor.querySelector(".CodeMirror") as
                (Element & { CodeMirror: { getValue: () => string } }) | null;

            return (
                codeMirror?.CodeMirror.getValue() ??
                (editor.querySelector("textarea") as HTMLTextAreaElement).value
            );
        });
    }

    private waitForMediaResponse() {
        return this.page.waitForResponse(
            (response) =>
                /\/admin\/appearance\/sections\/\d+\/media(\?|$)/.test(
                    response.url(),
                ) && response.request().method() === "POST",
        );
    }

    private async uploadAndWaitForDraft(
        input: Locator,
        file: MediaFile,
    ): Promise<void> {
        let storedName = "";

        const draftSaved = this.page.waitForResponse(
            (response) =>
                /\/admin\/appearance\/sections\/\d+\/draft(\?|$)/.test(
                    response.url(),
                ) &&
                response.request().method() === "POST" &&
                storedName !== "" &&
                (response.request().postData() ?? "").includes(storedName),
        );

        const [upload] = await Promise.all([
            this.waitForMediaResponse(),
            input.setInputFiles(file),
        ]);

        storedName =
            String((await upload.json()).path)
                .split("/")
                .pop() ?? "";

        await draftSaved;
    }

    async open(): Promise<void> {
        await this.visit("admin/appearance/themes/default/sections");

        await expect(this.createSectionButton).toBeVisible();
    }

    async createSection(type: string, name: string): Promise<void> {
        await this.open();
        await this.createSectionButton.click();
        await this.createForm.waitFor();
        await this.typeTile(type).click();
        await this.createForm.locator('input[name="name"]').fill(name);
        await this.saveSectionButton.click();

        await expect(
            this.page.getByText("Section created successfully"),
        ).toBeVisible();
        await expect(this.createForm).toBeHidden();
        await expect(this.sectionRow(name)).toHaveCount(1);
        await expect(this.closeDrawerButton).toHaveCount(1);
    }

    async openSection(name: string): Promise<void> {
        await this.open();
        await this.sectionName(name).click();

        await expect(this.closeDrawerButton).toHaveCount(1);
    }

    async openPageLayout(): Promise<void> {
        await this.open();
        await this.sectionRows
            .getByRole("button", { name: /Page layout$/ })
            .click();

        await expect(this.closeDrawerButton).toHaveCount(1);
    }

    async closeSection(): Promise<void> {
        await this.closeDrawerButton.click();

        await expect(this.closeDrawerButton).toHaveCount(0);
    }

    async addSlide(): Promise<void> {
        await this.addSlideButton.click();

        await expect(this.slideImageInput).toBeAttached();
    }

    async uploadSlideImage(file: MediaFile): Promise<void> {
        await this.uploadAndWaitForDraft(this.slideImageInput, file);
    }

    async attemptSlideImage(file: MediaFile): Promise<void> {
        await Promise.all([
            this.waitForMediaResponse(),
            this.slideImageInput.setInputFiles(file),
        ]);
    }

    async insertHtmlMedia(file: MediaFile): Promise<void> {
        await this.uploadAndWaitForDraft(this.htmlMediaInput, file);
    }

    async attemptHtmlMedia(file: MediaFile): Promise<void> {
        await Promise.all([
            this.waitForMediaResponse(),
            this.htmlMediaInput.setInputFiles(file),
        ]);
    }

    async fillField(label: string, value: string): Promise<void> {
        const draftSaved = this.page.waitForResponse(
            (response) =>
                /\/admin\/appearance\/sections\/\d+\/draft(\?|$)/.test(
                    response.url(),
                ) && response.request().method() === "POST",
        );

        await this.field(label).fill(value);

        await draftSaved;
    }

    async publishAll(): Promise<void> {
        const [response] = await Promise.all([
            this.page.waitForResponse((response) =>
                response.url().includes("/sections/publish"),
            ),
            this.publishAllButton.click(),
        ]);

        expect(response.ok()).toBeTruthy();

        await expect(this.publishAllButton).toHaveCount(0);
    }

    async discardAll(): Promise<void> {
        await this.discardAllButton.click();

        await expect(this.publishAllButton).toHaveCount(0);
    }

    async toggleStatus(name: string): Promise<void> {
        await this.statusToggle(name).click();
    }

    async dragSectionOnto(name: string, targetName: string): Promise<void> {
        const target = this.sectionRow(targetName);
        const box = await target.boundingBox();

        if (!box) {
            throw new Error(
                `Section "${targetName}" has no bounding box to drop onto`,
            );
        }

        await this.dragHandle(name).dragTo(target, {
            targetPosition: { x: box.width / 2, y: 4 },
        });

        await expect
            .poll(
                async () => {
                    const order = await this.readOrder();

                    return order.indexOf(name) < order.indexOf(targetName);
                },
                { message: `"${name}" never moved before "${targetName}"` },
            )
            .toBe(true);
    }

    async deleteSection(name: string): Promise<void> {
        await this.open();

        const row = this.sectionRow(name);

        await row.locator("button.icon-dots").click();
        await row.getByText("Delete", { exact: true }).click();
        await this.agreeButton.click();

        await this.expectUnpublishedChanges(name);
        await this.publishAll();
        await expect(row).toHaveCount(0);
    }

    async stageDesign(template: string): Promise<void> {
        const gallery = await this.page.context().newPage();
        try {
            await gallery.goto("/admin/appearance/themes");
            const card = gallery.locator(`[data-design="${template}"]`);
            await expect(card.getByRole("img")).toBeVisible();
            const preview = gallery.waitForEvent("popup");
            await card.getByRole("link", { name: /Preview/ }).click();
            const demo = await preview;
            await expect(demo.locator("[data-cover] img")).toBeVisible();
            await demo.close();
        } finally {
            await gallery.close();
        }
        const cookies = await this.page.context().cookies(this.page.url());
        const token = cookies.find((cookie) => cookie.name === "XSRF-TOKEN");
        if (!token) {
            throw new Error("Missing XSRF cookie for the admin session");
        }
        const response = await this.page.request.post(
            "/admin/appearance/themes/default/sections/templates",
            {
                headers: { "X-XSRF-TOKEN": decodeURIComponent(token.value) },
                form: { template },
                maxRedirects: 0,
            },
        );
        expect(response.status()).toBe(302);
        await this.page.reload();
        await expect(this.publishAllButton).toBeEnabled();
    }

    async expectTemplateInPreview(): Promise<void> {
        const frame = this.page.frameLocator("iframe");
        await expect(frame.locator("body")).toHaveAttribute(
            "data-brand-corners",
            "rounded",
        );
        await this.page
            .getByRole("button", { name: "Mobile", exact: true })
            .click();
        await expect
            .poll(() => frame.locator("body").evaluate(() => innerWidth))
            .toBe(390);
        await this.page
            .getByRole("button", { name: "Desktop", exact: true })
            .click();
        await expect
            .poll(() => frame.locator("body").evaluate(() => innerWidth))
            .toBe(1440);
    }

    async publishedAccent(): Promise<string> {
        const storefront = await this.page.context().newPage();

        try {
            await storefront.goto("/");
            return await storefront
                .locator("body")
                .evaluate((body) =>
                    body.style.getPropertyValue("--storefront-accent").trim(),
                );
        } finally {
            await storefront.close();
        }
    }

    async expectPublishedAccent(accent: string): Promise<void> {
        expect(await this.publishedAccent()).toBe(accent);
    }

    async changeTemplateAccent(accent: string): Promise<void> {
        await this.sectionRows
            .getByRole("button", { name: /Store branding$/ })
            .click();

        const color = this.page.getByRole("textbox", {
            name: "Button color (HEX)",
            exact: true,
        });
        const saved = this.page.waitForResponse(
            (response) =>
                new URL(response.url()).pathname.endsWith("/draft") &&
                response.request().method() === "POST" &&
                response.ok(),
        );

        await color.fill(accent);
        await color.press("Tab");
        await saved;

        await expect(
            this.page.frameLocator("iframe").locator("body"),
        ).toHaveAttribute(
            "style",
            new RegExp(`--storefront-accent: ${accent}`),
        );
        await this.closeSection();
    }

    async moveSectionUp(name: string): Promise<void> {
        const control = this.sectionRow(name)
            .filter({
                has: this.page.getByRole("button", {
                    name: "Active",
                    exact: true,
                }),
            })
            .getByRole("button", { name: `Move up ${name}`, exact: true });
        await control.focus();
        await control.press("Enter");
    }

    async reorderNativeCatalog(): Promise<void> {
        const region = this.page.getByRole("group", {
            name: "Catalog",
            exact: true,
        });
        const labels = region.locator("li span.flex-1");
        const moveUp = region.getByRole("button", {
            name: "Move up Catalog",
            exact: true,
        });

        await expect(labels).toHaveText(["Custom blocks", "Header", "Catalog"]);
        await moveUp.focus();
        await moveUp.press("Enter");
        await expect(labels).toHaveText(["Custom blocks", "Catalog", "Header"]);

        const target = region.getByRole("listitem").first();
        await region
            .getByRole("listitem")
            .last()
            .locator(".order-handle")
            .dragTo(target, {
                targetPosition: { x: 20, y: 4 },
            });
        await expect(labels).toHaveText(["Header", "Custom blocks", "Catalog"]);
    }

    async restorePreviousDesign(): Promise<void> {
        await this.page.getByText("Previous version", { exact: true }).click();
        await this.page
            .getByRole("checkbox", {
                name: "Publish the previous design immediately.",
            })
            .check();
        const restored = this.page.waitForResponse(
            (response) =>
                response.url().includes("/restore") &&
                response.request().method() === "POST",
        );
        await this.page
            .getByRole("button", { name: "Restore previous publication" })
            .click();
        expect((await restored).status()).toBe(302);
        await this.page.waitForLoadState();
    }

    async deleteSectionsIfPresent(names: string[]): Promise<void> {
        const failures: string[] = [];

        for (const name of names) {
            try {
                await this.open();

                if (await this.sectionRow(name).count()) {
                    await this.deleteSection(name);
                }
            } catch (error) {
                failures.push(`${name}: ${error}`);
            }
        }

        if (failures.length) {
            throw new Error(`Cleanup failed for:\n${failures.join("\n")}`);
        }
    }

    async readOrder(): Promise<string[]> {
        return (await this.sectionNames.allInnerTexts()).map((text) =>
            text.trim(),
        );
    }

    async expectSectionListed(name: string, type: string): Promise<void> {
        await expect(this.sectionRow(name)).toHaveCount(1);
        await expect(this.sectionRow(name)).toContainText(type);
    }

    async expectUploadRefused(message: string): Promise<void> {
        await expect(this.page.getByText(message)).toBeVisible();
    }

    async expectSlideImageShown(): Promise<void> {
        await expect(this.slideImagePreview).toBeVisible();

        await expect
            .poll(() =>
                this.slideImagePreview.evaluate(
                    (image: HTMLImageElement) => image.naturalWidth,
                ),
            )
            .toBeGreaterThan(0);
    }

    async expectNoSlideImage(): Promise<void> {
        await expect(this.slideImagePreview).toHaveCount(0);
    }

    async expectHtmlContains(fragment: string): Promise<void> {
        await expect.poll(() => this.readHtml()).toContain(fragment);
    }

    async expectHtmlEmpty(): Promise<void> {
        await expect.poll(() => this.readHtml()).toBe("");
    }

    async expectEditorFields(labels: string[]): Promise<void> {
        for (const label of labels) {
            await expect(
                this.field(label).or(
                    this.page
                        .locator("p")
                        .filter({ hasText: new RegExp(`^${label}$`) }),
                ),
            ).toBeVisible();
        }
    }

    async expectFieldValue(label: string, value: string): Promise<void> {
        await expect(this.field(label)).toHaveValue(value);
    }

    async expectUnpublishedChanges(name: string): Promise<void> {
        await expect(this.unsavedMarker(name)).toBeVisible();
    }

    async expectPublished(name: string): Promise<void> {
        await expect(this.unsavedMarker(name)).toHaveCount(0);
    }

    async expectSwitchedOff(name: string): Promise<void> {
        await expect(this.sectionName(name)).toHaveClass(/line-through/);
    }

    async expectSwitchedOn(name: string): Promise<void> {
        await expect(this.sectionName(name)).not.toHaveClass(/line-through/);
    }

    async expectOrderedBefore(
        first: string,
        second: string,
        activeOnly = false,
    ): Promise<void> {
        const names = activeOnly
            ? this.sectionRows.locator(
                  "span.truncate.font-medium:not(.line-through)",
              )
            : this.sectionNames;
        const order = (await names.allInnerTexts()).map((name) => name.trim());

        expect(order.indexOf(first)).toBeGreaterThanOrEqual(0);
        expect(order.indexOf(second)).toBeGreaterThan(order.indexOf(first));
    }

    async expectTypeNotOffered(type: string): Promise<void> {
        await this.open();
        await this.createSectionButton.click();
        await this.createForm.waitFor();

        await expect(this.typeTile(type)).toHaveCount(0);
    }
}
