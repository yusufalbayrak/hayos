import { describe, expect, test } from 'vitest'
import { moduleForPath } from '../modules'

describe('moduleForPath', () => {
  test('kok ve bilinmeyen yardimci yollar modulsuz kalir', () => {
    expect(moduleForPath('/')).toBeNull()
    expect(moduleForPath('/diff')).toBeNull()
  })
  test('modul kokleri ve alt yollari dogru modula baglanir', () => {
    expect(moduleForPath('/magaza')).toBe('store')
    expect(moduleForPath('/pages/5')).toBe('pages')
    expect(moduleForPath('/themes/edit')).toBe('themes')
    expect(moduleForPath('/seo-panosu/')).toBe('seo_panosu')
  })
})
