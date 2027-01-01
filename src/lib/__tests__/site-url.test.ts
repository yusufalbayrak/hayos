import { afterEach, describe, expect, it } from 'vitest'
import { siteOrigin, siteUrl } from '@/lib/site-url'

function setMeta(content: string): void {
  const existing = document.querySelector('meta[name="hayos-site-url"]')
  if (existing) {
    existing.setAttribute('content', content)
    return
  }
  const meta = document.createElement('meta')
  meta.setAttribute('name', 'hayos-site-url')
  meta.setAttribute('content', content)
  document.head.appendChild(meta)
}

afterEach(() => {
  document.querySelector('meta[name="hayos-site-url"]')?.remove()
})

describe('site-url', () => {
  it('meta yoksa göreli yolu korur', () => {
    expect(siteOrigin()).toBe('')
    expect(siteUrl('/assets/logo.png')).toBe('/assets/logo.png')
  })

  it('site kokeni varsa mutlak adres üretir', () => {
    setMeta('http://127.0.0.1:8090/')
    expect(siteOrigin()).toBe('http://127.0.0.1:8090')
    expect(siteUrl('/assets/logo.png')).toBe('http://127.0.0.1:8090/assets/logo.png')
    expect(siteUrl('uploads/a.jpg')).toBe('http://127.0.0.1:8090/uploads/a.jpg')
  })
})
