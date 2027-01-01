import { expect, type Page } from '@playwright/test'

export const ADMIN_USER = process.env.E2E_USER || 'e2e_admin'
export const ADMIN_PASS = process.env.E2E_PASS || 'e2e-pass-12345'
export const AUTHOR_USER = process.env.E2E_AUTHOR_USER || 'e2e_author'
export const AUTHOR_PASS = process.env.E2E_AUTHOR_PASS || 'e2e-author-12345'

export async function login(page: Page, username = ADMIN_USER, password = ADMIN_PASS): Promise<void> {
  await page.goto('/admin/login.php')
  await page.locator('#username').fill(username)
  await page.locator('#password').fill(password)
  await page.locator('button[type="submit"]').click()
  await page.waitForURL((url) => !url.pathname.endsWith('/login.php'), { timeout: 20_000 })
  await expect(page.locator('#page-content')).toBeVisible()
}

export async function gotoAdminRoute(page: Page, route: string): Promise<void> {
  await page.goto(`/admin/#${route}`)
  await expect(page.locator('#page-content')).toBeVisible()
}
