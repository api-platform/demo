import { Page } from "@playwright/test";

export abstract class AbstractPage {
  constructor(protected readonly page: Page) {
  }

  public async login() {
    await this.page.locator('input[value="Log in as admin"]').waitFor({ state: "visible", timeout: 30000 });
    await this.page.locator('input[value="Log in as admin"]').click();
    await this.page.waitForURL((url) => !url.pathname.startsWith("/oidc/"), { timeout: 30000, waitUntil: "domcontentloaded" });

    return this.page;
  }

  public async loginAsUser() {
    await this.page.locator('input[value="Log in as user"]').waitFor({ state: "visible", timeout: 30000 });
    await this.page.locator('input[value="Log in as user"]').click();
    await this.page.waitForURL((url) => !url.pathname.startsWith("/oidc/"), { timeout: 30000, waitUntil: "domcontentloaded" });

    return this.page;
  }
}
