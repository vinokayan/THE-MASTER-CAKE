import { expect, test } from "@playwright/test";
import AxeBuilder from "@axe-core/playwright";

test("real catalog supports search, categories, pagination, empty state and detail pricing", async ({ page }) => {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
  page.on("console", (message) => { if (message.type() === "error") errors.push(message.text()); });
  await page.goto("/products");
  await expect(page.getByRole("article")).toHaveCount(12);
  await page.getByRole("link", { name: "Next page" }).click();
  await expect(page).toHaveURL(/page=2/);
  await expect(page.getByRole("article")).toHaveCount(2);
  await page.getByLabel("Find something you’ll love").fill("QA Chocolate Cake 1");
  await page.getByRole("button", { name: "Search products" }).click();
  await expect(page).toHaveURL(/search=/);
  await expect(page.getByRole("article")).toHaveCount(6);
  await page.getByRole("link", { name: "QA Empty Collection", exact: true }).click();
  await expect(page.getByRole("heading", { name: "No matches this time" })).toBeVisible();
  await page.getByRole("link", { name: "Clear filters" }).click();
  await expect(page.getByRole("article")).toHaveCount(12);
  await page.getByRole("link", { name: /QA Chocolate Cake 1 From/ }).first().click();
  await expect(page.getByRole("heading", { name: "QA Chocolate Cake 1", exact: true })).toBeVisible();
  await page.getByRole("radio", { name: /24 cm/ }).check();
  await page.getByRole("spinbutton", { name: "QA Birthday Plaque quantity" }).fill("2");
  await expect(page.locator(".selection-total strong")).toContainText("230.000");
  await expect(page.getByRole("button", { name: "Online ordering coming soon" })).toBeDisabled();
  expect(errors).toEqual([]);
});

test("real register, session, logout, invalid login, and login; bearer token stays HttpOnly", async ({ page, context }) => {
  const email = `storefront-${Date.now()}@example.test`;
  await page.goto("/profile");
  await expect(page).toHaveURL(/\/login/);
  await page.getByRole("link", { name: "Create an account" }).click();
  await page.getByLabel("Full name").fill("Storefront QA Customer");
  await page.getByLabel("Email address").fill(email);
  await page.getByLabel("Password", { exact: true }).fill("CustomerQA123!");
  await page.getByLabel("Confirm password").fill("CustomerQA123!");
  const register = page.waitForResponse((response) => response.url().endsWith("/auth/register") && response.request().method() === "POST");
  await page.getByRole("button", { name: "Create account", exact: true }).click();
  const registration = await register;
  expect(registration.status()).toBe(201);
  await expect(page).toHaveURL(/\/profile$/);
  await expect(page.getByText(email, { exact: true })).toBeVisible();
  const cookie = (await context.cookies()).find((entry) => entry.name === "__Host-master_session");
  expect(cookie?.httpOnly).toBe(true);
  expect(cookie?.secure).toBe(true);
  expect(cookie?.sameSite).toBe("Lax");
  expect(await page.evaluate(() => document.cookie)).not.toContain("master_session");
  expect(await page.evaluate(() => JSON.stringify(localStorage))).not.toMatch(/token|password|session/i);
  const accessibility = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa"]).analyze();
  expect(accessibility.violations).toEqual([]);
  await page.getByRole("button", { name: "Sign out", exact: true }).click();
  await expect(page).toHaveURL(/logout=success/);
  const apiLogin = await context.request.post("/api/store/auth/login", {
    data: { email, password: "CustomerQA123!" }, headers: { Origin: "http://localhost:3000" },
  });
  expect(apiLogin.status()).toBe(200);
  expect((await apiLogin.json()).data.token).toBeUndefined();
  await context.request.post("/api/store/auth/logout", { data: {}, headers: { Origin: "http://localhost:3000" } });
  expect((await context.cookies()).some((entry) => entry.name.includes("master_session"))).toBe(false);
  await page.getByLabel("Email address").fill(email);
  await page.getByLabel("Password", { exact: true }).fill("IncorrectPassword!");
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page.locator(".form-error")).toBeVisible();
  await expect(page.getByLabel("Email address")).toHaveValue(email);
  await expect(page.getByLabel("Password", { exact: true })).toHaveValue("IncorrectPassword!");
  await page.getByLabel("Password", { exact: true }).fill("CustomerQA123!");
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page).toHaveURL(/\/profile$/);
  await page.getByRole("button", { name: "Sign out", exact: true }).click();
  await expect(page).toHaveURL(/logout=success/);
});

test("invalid session redirects and same-origin proxy rejects unsafe requests", async ({ page, context, request }) => {
  await context.addCookies([{ name: "__Host-master_session", value: "invalid-expired-token", url: "https://localhost:3000", httpOnly: true, secure: true, sameSite: "Lax" }]);
  await page.goto("/profile");
  await expect(page).toHaveURL(/expired=1/);
  await expect(page.getByRole("status")).toContainText("Your session has ended");
  const crossOrigin = await request.post("/api/store/auth/login", { data: { email: "no@example.test", password: "irrelevant" }, headers: { Origin: "https://untrusted.example" } });
  expect(crossOrigin.status()).toBe(403);
  expect((await request.get("/api/store/addresses")).status()).toBe(404);
  const invalidSize = await request.get("/api/store/products?per_page=500");
  expect(invalidSize.status()).toBe(422);
  expect((await invalidSize.json()).errors.per_page).toBeDefined();
});

test("accessible pages have no runtime errors or horizontal overflow at target widths", async ({ page }) => {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
  page.on("console", (message) => { if (message.type() === "error") errors.push(message.text()); });
  for (const path of ["/", "/products", "/products/e2e-cake-1", "/login", "/register"]) {
    await page.goto(path);
    for (const width of [320, 375, 768, 1024, 1440]) {
      await page.setViewportSize({ width, height: 900 });
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), `${path} at ${width}px`).toBe(true);
    }
    const accessibility = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa"]).analyze();
    expect(accessibility.violations, path).toEqual([]);
    if (path === "/") await page.screenshot({ path: test.info().outputPath("home-desktop.png"), fullPage: true });
  }
  expect(errors).toEqual([]);
});

test("mobile navigation, keyboard, dark theme, reduced motion and enlarged text", async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await page.emulateMedia({ reducedMotion: "reduce", colorScheme: "light" });
  await page.goto("/");
  await page.keyboard.press("Tab");
  await expect(page.getByRole("link", { name: "Skip to content" })).toBeFocused();
  await page.getByRole("button", { name: "Open navigation" }).click();
  await expect(page.getByRole("navigation", { name: "Mobile navigation" })).toBeVisible();
  await page.getByRole("navigation", { name: "Mobile navigation" }).getByRole("link", { name: "Explore the bakery" }).click();
  await expect(page).toHaveURL(/\/products$/);
  await expect(page.getByRole("navigation", { name: "Mobile navigation" })).toBeHidden();
  await page.getByLabel("Appearance").selectOption("dark");
  await page.reload();
  await expect(page.locator("html")).toHaveAttribute("data-theme", "dark");
  const darkAccessibility = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa"]).analyze();
  expect(darkAccessibility.violations).toEqual([]);
  for (const scale of [1, 1.25, 1.5, 2]) {
    await page.evaluate((value) => { document.documentElement.style.fontSize = `${value * 100}%`; }, scale);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), `Font scale ${scale}`).toBe(true);
  }
  expect(await page.getByRole("button", { name: "Search products" }).evaluate((element) => getComputedStyle(element).transitionDuration)).toBe("0s");
});
