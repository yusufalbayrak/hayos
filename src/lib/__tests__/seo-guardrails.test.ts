import { describe, expect, it } from 'vitest'
import { checkGuardrails, GUARD_LIMITS, type GuardrailInput } from '../seo-guardrails'

const base: GuardrailInput = {
  title: 'İbay Boya - Elektrostatik Toz Boya İkitelli',
  descr: 'İstanbul İkitelli’de elektrostatik toz boya uygulama fabrikası. Kumlama, fırın kürleme ve RAL renk seçenekleriyle hizmet veriyoruz.',
  slug: 'elektrostatik-toz-boya',
  body: '<p>Yeterince uzun bir gövde metni burada yer alıyor.</p><h2>Başlık</h2><p>İçerik.</p>',
  coverImage: 'assets/images/kapak.webp',
  coverAlt: 'Atölyede toz boya uygulaması yapılan metal parçalar',
}

describe('checkGuardrails', () => {
  it('temiz içerikte uyarı üretmez', () => {
    expect(checkGuardrails(base)).toEqual([])
  })

  it('başlık kısa/uzun sınırlarını SeoGate ile aynı eşikle uyarır', () => {
    const short = checkGuardrails({ ...base, title: 'Kısa başlık' })
    expect(short.map((i) => i.id)).toContain('title_short')
    const long = checkGuardrails({ ...base, title: 'A'.repeat(GUARD_LIMITS.titleMax + 1) })
    expect(long.map((i) => i.id)).toContain('title_long')
    // meta_title doluysa etkin başlık odur
    const meta = checkGuardrails({ ...base, title: 'Kısa', metaTitle: 'Meta başlık yeterince uzun bir başlık örneği bu' })
    expect(meta.map((i) => i.id)).not.toContain('title_short')
  })

  it('meta açıklama yok/kısa/uzun', () => {
    expect(checkGuardrails({ ...base, descr: '' }).map((i) => i.id)).toContain('desc_missing')
    expect(checkGuardrails({ ...base, descr: 'Kısa açıklama' }).map((i) => i.id)).toContain('desc_short')
    expect(checkGuardrails({ ...base, descr: 'B'.repeat(GUARD_LIMITS.descMax + 1) }).map((i) => i.id)).toContain('desc_long')
    expect(checkGuardrails({ ...base, metaDescription: 'C'.repeat(100), descr: '' }).map((i) => i.id)).not.toContain('desc_missing')
  })

  it('gövdede H1, eksik görsel altı ve ölü bağlantı uyarır', () => {
    const ids = checkGuardrails({
      ...base,
      body: '<h1>Çift başlık</h1><img src="a.webp"><img src="b.webp" alt=""><a href="#">boş</a><a href="javascript:void(0)">x</a>',
    }).map((i) => i.id)
    expect(ids).toContain('h1_in_body')
    expect(ids).toContain('img_alt')
    expect(ids).toContain('dead_link')
  })

  it('slug uzunluğu, kapak alt metni ve no-index uyarır', () => {
    expect(checkGuardrails({ ...base, slug: 'a'.repeat(61) }).map((i) => i.id)).toContain('slug_long')
    expect(checkGuardrails({ ...base, coverAlt: 'kısa' }).map((i) => i.id)).toContain('cover_alt')
    expect(checkGuardrails({ ...base, noIndex: true }).map((i) => i.id)).toContain('noindex')
    expect(checkGuardrails({ ...base, coverImage: '', coverAlt: '' }).map((i) => i.id)).not.toContain('cover_alt')
  })
})
