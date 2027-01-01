import { test, expect, type Page } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { login, gotoAdminRoute } from './helpers'

async function assertAccessible(page: Page, context: string): Promise<void> {
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze()
  const blocking = results.violations.filter((violation) => violation.impact === 'serious' || violation.impact === 'critical')
  const summary = blocking.map((violation) => `${violation.id}: ${violation.help} (${violation.nodes.length} öğe)\n` + violation.nodes.slice(0, 4).map((node) => `  - ${node.target.join(' ')} :: ${node.html.slice(0, 160)}`).join('\n')).join('\n')
  expect(blocking, `${context} erişilebilirlik ihlalleri:\n${summary}`).toEqual([])
}

test('giris sayfasi erisilebilirlik kapisi', async ({ page }) => {
  await page.goto('/admin/login.php')
  await expect(page.locator('#username')).toBeVisible()
  await assertAccessible(page, 'Giriş sayfası')
})

test('panel ve resmi tema galerisi erisilebilirlik kapisi', async ({ page }) => {
  await login(page)
  await assertAccessible(page, 'Panel')
  await gotoAdminRoute(page, '/themes')
  await expect(page.locator('section[aria-label="Resmi tema galerisi"]')).toBeVisible()
  await expect(page.frameLocator('iframe[title="DevTools tasarım önizlemesi"]').locator('h1')).toContainText('Ship your code')
  await assertAccessible(page, 'Temalar')
})

test('ayarlar sayfasi erisilebilirlik kapisi', async ({ page }) => {
  await login(page)
  await gotoAdminRoute(page, '/settings')
  await expect(page.getByRole('heading', { name: 'Ayarlar' })).toBeVisible()
  await assertAccessible(page, 'Ayarlar')
})

test('sistem durumu erisilebilirlik kapisi', async ({ page }) => {
  await login(page)
  await gotoAdminRoute(page, '/system')
  await expect(page.getByRole('heading', { name: 'Sistem Durumu' })).toBeVisible()
  await expect(page.getByText('Ortam ön kontrolü')).toBeVisible()
  await assertAccessible(page, 'Sistem Durumu')
})
