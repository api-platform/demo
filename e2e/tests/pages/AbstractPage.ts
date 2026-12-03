import { Page } from "@playwright/test";

export abstract class AbstractPage {
  constructor(protected readonly page: Page) {
  }

  public async login() {
    await this.page.locator('input[value="Log in as user"]').waitFor({ state: "visible", timeout: 30000 });
    await this.page.locator('input[value="Log in as user"]').click();
    await this.page.waitForURL((url) => !url.pathname.startsWith("/oidc/"), { timeout: 30000, waitUntil: "domcontentloaded" });

    return this.page;
  }

  public async getDefaultBook() {
    return this.page.getByTestId("book").filter({ hasText: "Hyperion" }).filter({ hasText: "Dan Simmons" }).first();
  }

  public async waitForDefaultBookToBeLoaded() {
    await (await this.getDefaultBook()).waitFor({ state: "visible" });

    return this.page;
  }
}
