import { test } from "../../setup";
import { ThemeGalleryPage } from "../../pages/admin/appearance/ThemeGalleryPage";

test.describe("theme gallery", () => {
    test("should fill the cover at desktop and mobile widths", async ({
        adminPage,
    }) => {
        await new ThemeGalleryPage(adminPage).expectCoverToFillPreview(
            "orilla",
        );
    });

    test("should group themes by whether they are installed", async ({
        adminPage,
    }) => {
        const themeGalleryPage = new ThemeGalleryPage(adminPage);

        await themeGalleryPage.expectThemesGroupedByInstallState();
    });
});
