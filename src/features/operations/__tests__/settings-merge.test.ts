import { describe, test, expect } from "vitest"
import { mergeSettings } from "../settings-page"

// Regresyon: mergeSettings once iki kademeli toplu dogrulama yapiyordu.
// `static_page_posts` bos (atanmamis sayfa) gelen bir kurulumda 1. kademe
// basarisiz, 2. kademe de (default da bos) basarisiz -> TUM ayarlar
// default'a donuyordu. Kullanici Ayarlar ekranini actiginda site adi, domain,
// yazar, SEO ve feature bayraklari gorunmez oluyor; tek bir alani duzeltip
// Kaydet'e basinca hepsi default ile UZERINE YAZILIYORDU.
describe("mergeSettings alan bazli dogrulama", () => {
  test("static_page_posts bos olsa diger ayarlar korunur", () => {
    const data = {
      site_name: 'HAYOS',
      domain: 'ornek.com',
      author_name: 'Yusuf',
      feature_comments: '1',
      static_page_posts: '', // sayfa atanmamis
    }
    const out = mergeSettings(data)
    expect(out.site_name).toBe('HAYOS')
    expect(out.domain).toBe('ornek.com')
    expect(out.author_name).toBe('Yusuf')
    expect(out.feature_comments).toBe('1')
    // gecersiz alan default'a duser
    expect(out.static_page_posts).toBe('')
  })

  test("gecersiz sayfa adi default'a duser, digerleri korunur", () => {
    const out = mergeSettings({ site_name: 'S', static_page_posts: 'cok-uzun-bir-deger' })
    expect(out.site_name).toBe('S')
    expect(out.static_page_posts).toBe('')
  })

  test("gecerli static_page_posts korunur", () => {
    const out = mergeSettings({ site_name: 'S', static_page_posts: '12' })
    expect(out.static_page_posts).toBe('12')
  })

  test("bayrak disi deger default'a duser", () => {
    // flag = z.literal('1').or(z.literal('0'))
    const out = mergeSettings({ site_name: 'S', feature_comments: 'true' })
    expect(out.feature_comments).toBe('1') // default
  })

  test("tum veri gecersiz olsa site_adi default'a duser", () => {
    const out = mergeSettings({ site_name: '' })
    expect(out.site_name).toBe('')
  })

  test("tanimsiz anahtarlar yok sayilir", () => {
    const out = mergeSettings({ site_name: 'S', bilinmeyen: 'x' } as Record<string, string | undefined>)
    expect(out.site_name).toBe('S')
    expect('bilinmeyen' in out).toBe(false)
  })
})

// Yerel is (schema.org LocalBusiness) alanlari: hepsi opsiyonel, doluysa
// dogrulanir. Gecersiz tek alan digerlerini dumur (mergeSettings'in temel
// soylesmesi), bos deger ise gecerlidir cunku alan opsiyonel.
describe("mergeSettings yerel is alanlari", () => {
  test("gecerli adres, koordinat ve saatler korunur", () => {
    const out = mergeSettings({
      site_name: 'S',
      address_street: 'Pik Dökümcüler Sanayi Sitesi B1 Blok No:4',
      address_locality: 'Başakşehir',
      address_region: 'İstanbul',
      postal_code: '34490',
      address_country: 'TR',
      geo_lat: '41.090386',
      geo_lng: '28.796772',
      opening_hours: 'Pzt-Cum 08:00-18:00; Cmt 09:00-13:00',
      price_range: '$$',
      area_served: 'İstanbul, Ankara',
    })
    expect(out.address_street).toBe('Pik Dökümcüler Sanayi Sitesi B1 Blok No:4')
    expect(out.address_locality).toBe('Başakşehir')
    expect(out.address_region).toBe('İstanbul')
    expect(out.postal_code).toBe('34490')
    expect(out.address_country).toBe('TR')
    expect(out.geo_lat).toBe('41.090386')
    expect(out.geo_lng).toBe('28.796772')
    expect(out.opening_hours).toBe('Pzt-Cum 08:00-18:00; Cmt 09:00-13:00')
    expect(out.price_range).toBe('$$')
    expect(out.area_served).toBe('İstanbul, Ankara')
  })

  test("bos deger gecerlidir (alanlar opsiyonel)", () => {
    const out = mergeSettings({ site_name: 'S', address_country: '', geo_lat: '', geo_lng: '' })
    expect(out.address_country).toBe('')
    expect(out.geo_lat).toBe('')
    expect(out.geo_lng).toBe('')
  })

  test("iki harf olmayan ulke kodu default'a duser, digerleri korunur", () => {
    const out = mergeSettings({ site_name: 'S', address_country: 'TUR', address_locality: 'Başakşehir' })
    expect(out.address_country).toBe('')
    expect(out.address_locality).toBe('Başakşehir')
  })

  test("aralik disi enlem default'a duser", () => {
    const out = mergeSettings({ site_name: 'S', geo_lat: '999', geo_lng: '28.796772' })
    expect(out.geo_lat).toBe('')
    expect(out.geo_lng).toBe('28.796772')
  })

  test("sayi olmayan koordinat default'a duser", () => {
    const out = mergeSettings({ site_name: 'S', geo_lat: 'abc', geo_lng: '28,796' })
    expect(out.geo_lat).toBe('')
    expect(out.geo_lng).toBe('')
  })

  test("sinir degerler kabul edilir", () => {
    const out = mergeSettings({ site_name: 'S', geo_lat: '90', geo_lng: '-180' })
    expect(out.geo_lat).toBe('90')
    expect(out.geo_lng).toBe('-180')
  })

  test("seo_gate_mode gecerli deger korunur", () => {
    expect(mergeSettings({ seo_gate_mode: 'strict' }).seo_gate_mode).toBe('strict')
    expect(mergeSettings({ seo_gate_mode: 'off' }).seo_gate_mode).toBe('off')
  })

  test("seo_gate_mode gecersiz/bos deger default'a (warn) duser", () => {
    expect(mergeSettings({ seo_gate_mode: 'katı' }).seo_gate_mode).toBe('warn')
    expect(mergeSettings({ seo_gate_mode: '' }).seo_gate_mode).toBe('warn')
    expect(mergeSettings({}).seo_gate_mode).toBe('warn')
  })
})
