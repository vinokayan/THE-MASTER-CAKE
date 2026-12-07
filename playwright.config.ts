import { defineConfig, devices } from "@playwright/test";

export default defineConfig({
  testDir: "./tests/e2e",
  fullyParallel: false,
  workers: 1,
  timeout: 45000,
  retries: 0,
  reporter: [["list"], ["html", { open: "never" }]],
  use: { baseURL: "http://localhost:3000", trace: "retain-on-failure", screenshot: "only-on-failure" },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"], ...(process.env.PLAYWRIGHT_CHANNEL ? { channel: process.env.PLAYWRIGHT_CHANNEL } : {}) } }],
  webServer: [
    { command: "node tests/start-api.mjs", url: "http://127.0.0.1:8011/api/v1/categories", reuseExistingServer: false, timeout: 60000 },
    { command: "npm run start -- --port 3000", url: "http://localhost:3000", reuseExistingServer: false, timeout: 60000,
      env: { LARAVEL_API_URL: "http://127.0.0.1:8011/api/v1", APP_ORIGIN: "http://localhost:3000" } },
  ],
});
