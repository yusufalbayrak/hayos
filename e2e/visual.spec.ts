import { test, expect } from '@playwright/test'
import { login, gotoAdminRoute } from './helpers'

test.skip(process.env.E2E_SKIP_VISUAL === '1', 'Visual baselines skipped in this environment')

test('login page', async ({ page }) => {
  await page.goto('/admin/login.php')
  await expect(page.locator('#username')).toBeVisible()
  await expect(page.locator('#password')).toBeVisible()
  await page.waitForTimeout(300)
  await expect(page).toHaveScreenshot('login-page.png')
})

test('themes gallery', async ({ page }) => {
  await login(page)
  await gotoAdminRoute(page, '/themes')
  await expect(page.frameLocator('iframe[title="DevTools tasarım önizlemesi"]').locator('h1')).toContainText('Ship your code')
  await expect(page.frameLocator('iframe[title="Cocoon tasarım önizlemesi"]').locator('h1')).toBeVisible()
  await page.waitForTimeout(1200)
  const gallery = page.locator('section[aria-label="Resmi tema galerisi"]')
  await expect(gallery).toHaveScreenshot('themes-gallery.png', { mask: [page.locator('iframe')], animations: 'disabled' })
})
