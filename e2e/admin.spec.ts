import { test, expect } from '@playwright/test'
import { login, gotoAdminRoute, AUTHOR_USER, AUTHOR_PASS } from './helpers'

test('admin paneli, resmi tema galerisi ve onizlemeler', async ({ page }) => {
  await login(page)
  await expect(page.locator('#page-content')).toContainText(/Panel|Hızlı Erişim/i)
  await gotoAdminRoute(page, '/themes')
  await expect(page.locator('section[aria-label="Resmi tema galerisi"]')).toBeVisible()
  await expect(page.getByText('DevTools', { exact: true })).toBeVisible()
  await expect(page.getByText('Cocoon', { exact: true })).toBeVisible()
  await expect(page.getByText('AstroWind', { exact: true })).toBeVisible()
  await expect(page.locator('iframe[title*="tasarım önizlemesi"]')).toHaveCount(24)
  await expect(page.frameLocator('iframe[title="AstroWind tasarım önizlemesi"]').locator('main h1')).toBeVisible()
  await expect(page.frameLocator('iframe[title="DevTools tasarım önizlemesi"]').locator('h1')).toContainText('Ship your code')

  const response = await page.request.get('/admin/api/themes_gallery.php')
  expect(response.ok()).toBeTruthy()
  const json = await response.json() as { ok: boolean; themes: Array<{ slug: string }> }
  expect(json.ok).toBe(true)
  expect(json.themes.map((theme) => theme.slug)).toEqual(expect.arrayContaining(['devtools', 'astrowind', 'pulse', 'celestial', 'lawgroup', 'amelia-james']))
})


test('tema galerisi arama, kategori, gorunum ve siralama', async ({ page }) => {
  await login(page)
  await gotoAdminRoute(page, '/themes')
  const cards = page.locator('section[aria-label="Resmi tema galerisi"] [data-slot="card"]')
  await expect(cards).toHaveCount(24)
  await page.getByPlaceholder('Tema ara…').fill('Cocoon')
  await expect(cards).toHaveCount(1)
  await expect(cards.first()).toContainText('Cocoon')
  await page.getByRole('button', { name: 'Aramayı temizle' }).click()
  await expect(cards).toHaveCount(24)
  await page.getByRole('button', { name: 'Kategoriler', exact: true }).click()
  await page.getByRole('menuitemcheckbox', { name: /^Restoran/ }).click()
  await expect(cards).toHaveCount(3)
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'Filtreleri temizle' }).click()
  await expect(cards).toHaveCount(24)
  await page.getByRole('button', { name: 'Görünüm', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'Koyu', exact: true }).click()
  await expect(cards).toHaveCount(6)
  await page.getByRole('button', { name: 'Filtreleri temizle' }).click()
  await expect(cards).toHaveCount(24)
  await page.getByRole('button', { name: 'Sıralama', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'İsme göre A-Z' }).click()
  await expect(cards.first()).toContainText('Amelia & James')
})

test('yazar rolunde paket disi rota ve API kapisi', async ({ page }) => {
  await login(page, AUTHOR_USER, AUTHOR_PASS)
  await gotoAdminRoute(page, '/media')
  await expect(page.getByRole('heading', { name: 'Bu bölüm paketinizde yok' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Panele dön' })).toBeVisible()

  const mediaStatus = await page.evaluate(async () => (await fetch('/admin/api/media_list.php', { credentials: 'include' })).status)
  expect(mediaStatus).toBe(403)
  const postsStatus = await page.evaluate(async () => (await fetch('/admin/api/posts_list.php', { credentials: 'include' })).status)
  expect(postsStatus).toBe(200)
})

test('mobil panelde hizli eylemler gorunur', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await login(page)
  const quick = page.locator('[aria-label="Hızlı Erişim"]')
  await expect(quick).toBeVisible()
  await expect(quick.getByRole('link', { name: 'Yeni yazı' })).toBeVisible()
  await expect(quick.getByRole('link', { name: 'Medya' })).toBeVisible()
  await expect(quick.getByRole('button', { name: /Yayınla/ })).toBeVisible()
})
