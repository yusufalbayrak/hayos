import { defineConfig } from '@playwright/test'

const port = process.env.E2E_PORT || '8099'
const baseURL = process.env.E2E_BASE_URL || `http://panel.localhost:${port}`

export default defineConfig({
  testDir: './e2e',
  timeout: 45_000,
  expect: {
    timeout: 10_000,
    toHaveScreenshot: { maxDiffPixelRatio: 0.02, animations: 'disabled' },
  },
  fullyParallel: false,
  workers: 1,
  reporter: [['list']],
  snapshotPathTemplate: '{testDir}/__screenshots__/{arg}{ext}',
  use: {
    baseURL,
    channel: 'chrome',
    headless: true,
    viewport: { width: 1440, height: 900 },
    colorScheme: 'light',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  globalSetup: './e2e/global-setup.ts',
  globalTeardown: './e2e/global-teardown.ts',
  webServer: process.env.E2E_BASE_URL
    ? undefined
    : {
        command: 'node e2e/server.mjs',
        url: `${baseURL}/admin/login.php`,
        reuseExistingServer: true,
        timeout: 60_000,
      },
})
